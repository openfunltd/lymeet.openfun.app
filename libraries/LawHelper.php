<?php
/**
 * 法律：法律列表、法律頁（修法進度）。
 * 修法進度取自 LYAPI 的本屆審議中進度（/law/{id}/progress）和歷次三讀版本（/law_versions），
 * 只列審查會議、黨團協商、三讀會議這三段，每一步都帶會議代碼，可以點到那場會議。
 */
class LawHelper
{
    const STEP_ORDER = ['院會一讀', '委員會審查', '院會決定逕付二讀', '排入院會討論', '院會二讀', '院會三讀'];

    /** 法律基本資料；找不到丟 LYAPI_NotFound */
    public static function get($code)
    {
        try {
            $res = LYAPI::apiQuery(LYAPI::path(['law', $code]), "法律 {$code}");
        } catch (LYAPI_NotFound $e) {
            throw $e;
        }
        $l = $res->data ?? $res;
        if (empty($l->法律編號)) {
            throw new LYAPI_NotFound("law {$code}");
        }
        return $l;
    }

    /** 本站有會議討論過的法律：依議案數排序（第 8–11 屆議案的法律編號統計） */
    public static function listLaws()
    {
        $qs = LYAPI::qs(['屆:' => '8,11', 'limit' => 0, 'agg' => '法律編號', 'agg_size' => 500]);
        $res = LYAPI::apiQuery("/bills?{$qs}", '有議案的法律（依議案數）');
        $out = [];
        foreach ($res->aggs[0]->buckets ?? [] as $b) {
            $code = is_array($b->法律編號) ? ($b->法律編號[0] ?? '') : $b->法律編號;
            $name = $b->{'法律編號:str'} ?? $code;
            $name = is_array($name) ? ($name[0] ?? $code) : $name;
            if ($code === '' or $name === '') {
                continue;
            }
            $out[] = ['code' => $code, 'name' => $name, 'count' => intval($b->count)];
        }
        $reviewed = self::lastReviewed();
        $passed = self::lastPassed(array_column($out, 'code'));
        $report = self::lastReport();
        foreach ($out as &$l) {
            $l['reviewed'] = $reviewed[$l['code']] ?? null;
            $l['passed'] = $passed[$l['code']] ?? null;
            $l['report'] = $report[$l['code']] ?? null;
        }
        unset($l);
        // 預設依最近審查，沒有審查過的依最近三讀
        usort($out, fn($a, $b) => [$b['reviewed'] ?? '', $b['passed'] ?? '', $a['name']] <=> [$a['reviewed'] ?? '', $a['passed'] ?? '', $b['name']]);
        return $out;
    }

    /**
     * 每部法最近一次在委員會（含聯席會議）審查的日期：議事網關係文書列了這部法議案的會議。
     * 從新到舊掃第 8 屆以來全部委員會會議，每部法取第一次出現的日期；一天算一次。
     * @return [法律編號 => 'Y-m-d']
     */
    public static function lastReviewed()
    {
        $out = [];
        $today = SiteHelper::today();   // 已排定還沒開的會議不算
        for ($page = 1; $page <= 10; $page ++) {
            $qs = LYAPI::qs(['會議種類' => ['委員會', '聯席會議'], '屆:' => '8,11', 'sort' => '日期>', 'limit' => 1000, 'page' => $page,
                'output_fields' => ['會議代碼', '日期', '議事網資料.關係文書.議案.法律編號']]);
            $res = LYAPI::cachedQuery("/meets?{$qs}", "委員會會議審查的法律（第 {$page} 頁）");
            foreach ($res->meets ?? [] as $m) {
                $date = ((array)($m->日期 ?? []))[0] ?? null;
                foreach ((array)($m->議事網資料 ?? []) as $r) {
                    foreach ((array)($r->關係文書->議案 ?? []) as $doc) {
                        foreach ((array)($doc->法律編號 ?? []) as $c) {
                            if ($date and $date <= $today and !isset($out[$c])) {
                                $out[$c] = $date;
                            }
                        }
                    }
                }
            }
            if ($page >= ($res->total_page ?? 0)) {
                break;
            }
        }
        return $out;
    }

    /**
     * 每部法最近一次三讀的日期：LYAPI 法律的「最新版本」日期就是三讀那天。一天抓一次。
     * @return [法律編號 => 'Y-m-d']
     */
    public static function lastPassed(array $codes)
    {
        $out = [];
        foreach (array_chunk($codes, 100) as $i => $chunk) {
            $qs = LYAPI::qs(['法律編號' => $chunk, 'limit' => 100, 'output_fields' => ['法律編號', '最新版本']]);
            $res = LYAPI::cachedQuery("/laws?{$qs}", '法律最近一次三讀（第 ' . ($i + 1) . ' 批）');
            foreach ($res->laws ?? [] as $l) {
                if (!empty($l->最新版本->日期)) {
                    $out[$l->法律編號] = $l->最新版本->日期;
                }
            }
        }
        return $out;
    }

    /**
     * 每部法最近一次審查報告的發布日期：提案來源是「審查報告」的議案，提案日期是委員會發文那天。一天抓一次。
     * @return [法律編號 => 'Y-m-d']
     */
    public static function lastReport()
    {
        $out = [];
        for ($page = 1; $page <= 10; $page ++) {
            $qs = LYAPI::qs(['提案來源' => '審查報告', '屆:' => '8,11', 'sort' => '提案日期>', 'limit' => 1000, 'page' => $page,
                'output_fields' => ['法律編號', '提案日期']]);
            $res = LYAPI::cachedQuery("/bills?{$qs}", "審查報告的法律（第 {$page} 頁）");
            foreach ($res->bills ?? [] as $b) {
                foreach ((array)($b->法律編號 ?? []) as $c) {
                    if (!empty($b->提案日期) and !isset($out[$c])) {
                        $out[$c] = $b->提案日期;
                    }
                }
            }
            if ($page >= ($res->total_page ?? 0)) {
                break;
            }
        }
        return $out;
    }

    /** 搜尋用：名稱符合的法律 */
    public static function search($q, $limit = 10)
    {
        $qs = LYAPI::qs(['q' => '"' . trim($q, '"') . '"', 'limit' => $limit, 'output_fields' => ['法律編號', '名稱', '其他名稱', '別名']]);
        try {
            $res = LYAPI::apiQuery("/laws?{$qs}", "名稱符合「{$q}」的法律");
        } catch (Exception $e) {
            return [];
        }
        $out = [];
        foreach ($res->laws ?? [] as $l) {
            $out[] = ['code' => $l->法律編號, 'name' => $l->名稱];
        }
        return $out;
    }

    /** 議案流程的一步 → 步驟名稱（只用六種；對不上的回 null） */
    public static function stepLabel($f)
    {
        $s = trim((string)($f->狀態 ?? ''));
        $where = trim((string)($f->{'院會/委員會'} ?? ''));
        if ($where !== '' and $where !== '院會') {
            if (preg_match('#協商#u', $where)) {
                return '黨團協商';
            }
            return preg_match('#發文#u', $s) ? null : '委員會審查';
        }
        if ($where === '') {
            return null;
        }
        if (preg_match('#交付審查|排入院會 ?\(交#u', $s)) {
            return '院會一讀';
        }
        if (preg_match('#逕付二讀#u', $s)) {
            return '院會決定逕付二讀';
        }
        if (preg_match('#三讀#u', $s)) {
            return '院會三讀';
        }
        if (preg_match('#二讀#u', $s)) {
            return '院會二讀';
        }
        if (preg_match('#討論事項#u', $s)) {
            return '排入院會討論';
        }
        return null;
    }

    /**
     * 一件議案走過的步驟：[['l' => 步驟, 'id' => 會議代碼, 'date' => 日期, 'committee' => 委員會, 'more' => [再排進的院會]]]
     */
    public static function billSteps($bill)
    {
        $out = [];
        foreach ((array)($bill->議案流程 ?? []) as $f) {
            $l = self::stepLabel($f);
            if (!$l) {
                continue;
            }
            $id = $f->會議代碼 ?? '';
            $dates = (array)($f->日期 ?? []);
            $date = $dates ? min($dates) : '';
            $prev = $out ? $out[count($out) - 1] : null;
            if ($prev and $prev['l'] === $l and ($prev['id'] === $id or $l === '院會一讀' or ($l === '委員會審查' and !$id))) {
                continue;
            }
            if ($prev and $prev['l'] === $l and $l === '排入院會討論' and $id) {
                $out[count($out) - 1]['more'][] = ['id' => $id, 'date' => $date];
                continue;
            }
            $out[] = ['l' => $l, 'id' => $id, 'date' => $date, 'committee' => in_array($l, ['委員會審查', '黨團協商']) ? trim((string)$f->{'院會/委員會'}) : '', 'more' => []];
        }
        return $out;
    }

    const STAGES = ['審查會議', '黨團協商', '三讀會議'];

    /**
     * 法律頁的修法進度：本屆審議中的修法（/law/{code}/progress）＋歷次三讀版本（/law_versions），
     * 每組只列三段有會議的步驟：審查會議 → 黨團協商 → 三讀會議（院會二讀、三讀）。
     * 一讀、咨請公布、總統公布不列；三段都沒有會議的組（只有一讀、或 2010 年以前沒有會議資料的版本）不列。
     * 審議中的組只留排進這組會議議程的提案。$meets 回傳卡片上所有會議的資料（會議代碼 => MeetHelper::decorate）。
     * @return array of ['kind' => 審議中|三讀, 'term', 'date', 'action', 'version_id', 'bills' => [議案編號 => 第一提案人], 'signers' => [議案編號 => 提案＋連署人數（「等20人」的 20，黨團、機關為 null）], 'articles' => [條號], 'stages' => [段 => [會議代碼 => 日期]], 'promulgated']
     */
    public static function processes($code, &$meets = [])
    {
        $groups = [];
        try {
            $res = LYAPI::apiQuery(LYAPI::path(['law', $code, 'progress']), "法律 {$code} 審議中的進度");
            foreach ((array)($res->歷程 ?? []) as $g) {
                $groups[] = ['kind' => '審議中', 'logs' => (array)($g->bill_log ?? []), 'date' => null, 'action' => null, 'version_id' => null];
            }
        } catch (LYAPI_NotFound $e) {
        }
        $qs = LYAPI::qs(['法律編號' => $code, 'limit' => 100, 'output_fields' => ['版本編號', '日期', '動作', '歷程']]);
        $res = LYAPI::apiQuery("/law_versions?{$qs}", "法律 {$code} 的歷次版本");
        foreach ((array)($res->lawversions ?? []) as $v) {
            $groups[] = ['kind' => '三讀', 'logs' => (array)($v->歷程 ?? []), 'date' => $v->日期 ?? null, 'action' => $v->動作 ?? null, 'version_id' => $v->版本編號];
        }

        $out = [];
        foreach ($groups as $g) {
            $stages = array_fill_keys(self::STAGES, []);
            $bills = []; // 議案編號 => 第一提案人
            $promulgated = null;
            $third = null;
            foreach ($g['logs'] as $l) {
                $step = $l->進度 ?? '';
                $id = $l->會議代碼 ?? '';
                if ($step === '一讀') {
                    // 關係文書：法律版本的歷程是陣列，進度（/law/{id}/progress）是單一物件
                    $doc = is_array($l->關係文書 ?? null) ? ($l->關係文書[0] ?? null) : ($l->關係文書 ?? null);
                    if ($no = $doc->billNo ?? null and !isset($bills[$no])) {
                        $bills[$no] = self::trimProposer((string)($l->主提案 ?? ''));
                    }
                } elseif ($step === '總統公布') {
                    $promulgated = $l->會議日期 ?? null;
                } elseif ($step === '三讀') {
                    $third = $l->會議日期 ?? $third;
                }
                if ($id === '') {
                    continue;
                }
                if (strpos($step, '委員會') === 0) {
                    $stage = '審查會議';
                } elseif ($step === '黨團協商') {
                    $stage = '黨團協商';
                } elseif (strpos($step, '二讀') === 0 or $step === '三讀') {
                    $stage = '三讀會議';
                } else {
                    continue;
                }
                $date = $l->會議日期 ?? '';
                if (!isset($stages[$stage][$id]) or $date < $stages[$stage][$id]) {
                    $stages[$stage][$id] = $date;
                }
            }
            if (!array_filter($stages)) {
                continue;
            }
            foreach ($stages as $k => $v) {
                asort($v);
                $stages[$k] = $v;
            }
            // 屆別：取第一場會議代碼裡的屆（院會-11-6-8、委員會-11-6-36-9），給 LawTrace 審議中進度的連結用
            $term = null;
            foreach ($stages as $ms) {
                foreach (array_keys($ms) as $id) {
                    if (!$term and preg_match('#^[^-]+-(\d+)-\d+-#u', $id, $mm)) {
                        $term = intval($mm[1]);
                    }
                }
            }
            $out[] = [
                'kind' => $g['kind'],
                'term' => $term,
                'date' => $g['date'] ?? $third,
                'action' => $g['action'],
                'version_id' => $g['version_id'],
                'bills' => $bills,
                'articles' => [],
                'stages' => $stages,
                'promulgated' => $promulgated,
            ];
        }
        // 會議資料（卡片上的會議名稱、議程裡的議案）
        $ids = [];
        foreach ($out as $p) {
            foreach ($p['stages'] as $ms) {
                $ids = array_merge($ids, array_keys($ms));
            }
        }
        $meets = MeetHelper::getMeets($ids);
        // 審議中的組：LYAPI 會把只有一讀、還沒審查的提案也併進最近一次審查的組，
        // 這裡只留真的排進這組會議議程的提案（議事網關係文書的議案）；一件都不剩的組不列
        $pending_ids = [];
        foreach ($out as $p) {
            if ($p['kind'] === '審議中') {
                foreach ($p['stages'] as $ms) {
                    $pending_ids = array_merge($pending_ids, array_keys($ms));
                }
            }
        }
        $agenda = []; // 會議代碼 => [議案編號 => true]
        foreach (array_chunk(array_values(array_unique($pending_ids)), 50) as $chunk) {
            $qs = LYAPI::qs(['會議代碼' => $chunk, 'limit' => count($chunk), 'output_fields' => ['會議代碼', '議事網資料.關係文書.議案.議案編號']]);
            $res = LYAPI::apiQuery("/meets?{$qs}", '審議中會議議程裡的議案');
            foreach ((array)($res->meets ?? []) as $m) {
                foreach ((array)($m->議事網資料 ?? []) as $pp) {
                    foreach ((array)($pp->關係文書->議案 ?? []) as $b) {
                        $agenda[$m->會議代碼][(string)($b->議案編號 ?? '')] = true;
                    }
                }
            }
        }
        // 院會、黨團協商的議程常列審查報告或協商版本而不是原提案，所以也看提案自己的議案流程有沒有走到這組的會議
        $pending_bills = [];
        foreach ($out as $p) {
            if ($p['kind'] === '審議中') {
                $pending_bills = array_merge($pending_bills, array_map('strval', array_keys($p['bills'])));
            }
        }
        $flow_meets = []; // 議案編號 => [會議代碼 => true]
        foreach (array_chunk(array_values(array_unique($pending_bills)), 100) as $chunk) {
            $qs = LYAPI::qs(['議案編號' => $chunk, 'limit' => count($chunk), 'output_fields' => ['議案編號', '議案流程']]);
            $res = LYAPI::apiQuery("/bills?{$qs}", '審議中提案的議案流程');
            foreach ((array)($res->bills ?? []) as $b) {
                foreach ((array)($b->議案流程 ?? []) as $f) {
                    if (!empty($f->會議代碼)) {
                        $flow_meets[(string)$b->議案編號][$f->會議代碼] = true;
                    }
                }
            }
        }
        foreach ($out as $i => $p) {
            if ($p['kind'] !== '審議中') {
                continue;
            }
            $card_ids = [];
            $on_agenda = [];
            foreach ($p['stages'] as $ms) {
                foreach (array_keys($ms) as $id) {
                    $card_ids[$id] = true;
                    $on_agenda += $agenda[$id] ?? [];
                }
            }
            $out[$i]['bills'] = array_filter($p['bills'], fn($no) => isset($on_agenda[(string)$no])
                or array_intersect_key($flow_meets[(string)$no] ?? [], $card_ids), ARRAY_FILTER_USE_KEY);
            if (!$out[$i]['bills']) {
                unset($out[$i]);
            }
        }
        $out = array_values($out);
        self::attachSigners($out);
        self::attachArticles($out);
        // 審議中的在前（依最近一場會議），三讀的依三讀日期新到舊
        $last = fn($p) => max(array_merge([''], ...array_map('array_values', array_values($p['stages']))));
        usort($out, function ($a, $b) use ($last) {
            if ($a['kind'] !== $b['kind']) {
                return $a['kind'] === '審議中' ? -1 : 1;
            }
            return $a['kind'] === '審議中' ? strcmp($last($b), $last($a)) : strcmp($b['date'] ?? '', $a['date'] ?? '');
        });
        return $out;
    }

    /** 「本院委員張雅琳等20人」→「張雅琳」 */
    public static function trimProposer($s)
    {
        $s = preg_replace('#^本院(委員)?#u', '', trim($s));
        return preg_replace('#等\d+人$#u', '', $s);
    }

    /** 每件提案的人數：議案的「提案單位/提案委員」（「本院委員張雅琳等20人」）；第一提案人缺的也從這裡補 */
    protected static function attachSigners(array &$procs)
    {
        $nos = [];
        foreach ($procs as $p) {
            $nos = array_merge($nos, array_map('strval', array_keys($p['bills'])));
        }
        $units = [];
        foreach (array_chunk(array_values(array_unique($nos)), 100) as $chunk) {
            $qs = LYAPI::qs(['議案編號' => $chunk, 'limit' => count($chunk), 'output_fields' => ['議案編號', '提案單位/提案委員']]);
            $res = LYAPI::apiQuery("/bills?{$qs}", '提案的提案人與人數');
            foreach ((array)($res->bills ?? []) as $b) {
                $units[(string)$b->議案編號] = trim((string)($b->{'提案單位/提案委員'} ?? ''));
            }
        }
        foreach ($procs as $i => $p) {
            $procs[$i]['signers'] = [];
            foreach ($p['bills'] as $no => $who) {
                $unit = $units[(string)$no] ?? '';
                $procs[$i]['signers'][$no] = preg_match('#等(\d+)人$#u', $unit, $m) ? intval($m[1]) : null;
                if ($who === '' and $unit !== '') {
                    $procs[$i]['bills'][$no] = self::trimProposer($unit);
                }
            }
        }
    }

    /**
     * 每組修了哪些條文：三讀的取那個版本裡版本追蹤=new 的條文（這一版修過的）；
     * 審議中的取各提案條文對照表的條號（跟 LawTrace 一樣）。刪除的條文不會出現在三讀版本裡。
     */
    protected static function attachArticles(array &$procs)
    {
        $pending_bills = [];
        foreach ($procs as $i => $p) {
            if ($p['version_id']) {
                $qs = LYAPI::qs(['版本編號' => $p['version_id'], 'limit' => 1000, 'output_fields' => ['條號', '版本追蹤', '順序']]);
                $res = LYAPI::apiQuery("/law_contents?{$qs}", "{$p['version_id']} 修了哪些條文");
                $rows = array_filter((array)($res->lawcontents ?? []), fn($c) => ($c->版本追蹤 ?? '') === 'new' and preg_match('#^第.+條#u', $c->條號 ?? ''));
                usort($rows, fn($a, $b) => ($a->順序 ?? 0) <=> ($b->順序 ?? 0));
                $procs[$i]['articles'] = array_values(array_map(fn($c) => $c->條號, $rows));
            } else {
                $pending_bills = array_merge($pending_bills, array_keys($p['bills']));
            }
        }
        if (!$pending_bills) {
            return;
        }
        $by_bill = [];
        foreach (array_chunk(array_values(array_unique($pending_bills)), 100) as $chunk) {
            $qs = LYAPI::qs(['議案編號' => $chunk, 'limit' => count($chunk), 'output_fields' => ['議案編號', '對照表']]);
            $res = LYAPI::apiQuery("/bills?{$qs}", '審議中提案的條文對照表');
            foreach ((array)($res->bills ?? []) as $b) {
                foreach ((array)($b->對照表 ?? []) as $t) {
                    foreach ((array)($t->rows ?? []) as $r) {
                        $text = (string)($r->修正 ?? $r->增訂 ?? $r->條文 ?? '');
                        if (preg_match('#^\s*(第[一二三四五六七八九十百千零〇]+條(之[一二三四五六七八九十]+)?)#u', str_replace('　', ' ', $text), $m)) {
                            $by_bill[$b->議案編號][] = $m[1];
                        }
                    }
                }
            }
        }
        foreach ($procs as $i => $p) {
            if ($p['version_id']) {
                continue;
            }
            $arts = [];
            foreach (array_keys($p['bills']) as $no) {
                foreach ($by_bill[$no] ?? [] as $a) {
                    $arts[$a] = self::articleOrder($a);
                }
            }
            asort($arts);
            $procs[$i]['articles'] = array_keys($arts);
        }
    }

    /** 「第二十八條之一」→ 28.01，排序用 */
    public static function articleOrder($a)
    {
        $num = function ($s) {
            $d = ['零' => 0, '〇' => 0, '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5, '六' => 6, '七' => 7, '八' => 8, '九' => 9];
            $total = 0;
            $cur = 0;
            foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $c) {
                if (isset($d[$c])) {
                    $cur = $d[$c];
                } elseif ($c === '十' or $c === '百' or $c === '千') {
                    $unit = ['十' => 10, '百' => 100, '千' => 1000][$c];
                    $total += ($cur ?: 1) * $unit;
                    $cur = 0;
                }
            }
            return $total + $cur;
        };
        if (!preg_match('#^第(.+?)條(之(.+))?$#u', $a, $m)) {
            return 99999;
        }
        return $num($m[1]) + (isset($m[3]) ? $num($m[3]) / 100 : 0);
    }

    /** 修法進度裡會議的短名稱：第 N 次院會、委員會名稱、公聽會、黨團協商 */
    public static function meetLabel($id, $m = null)
    {
        if (preg_match('#^(臨時會)?院會-\d+-\d+-(\d+(-\d+)?)$#', $id, $mm)) {
            return ($mm[1] ? '臨時會' : '') . '第 ' . $mm[2] . ' 次院會';
        }
        if (strpos($id, '黨團協商') === 0) {
            return '黨團協商';
        }
        if (strpos($id, '公聽會') === 0) {
            return '公聽會';
        }
        if ($m and $m->committees) {
            return implode('、', $m->committees) . (strpos($id, '聯席會議') === 0 ? '聯席會議' : '');
        }
        return strpos($id, '聯席會議') === 0 ? '聯席會議' : '委員會';
    }

}
