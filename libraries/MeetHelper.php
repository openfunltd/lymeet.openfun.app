<?php
/**
 * 會議相關的資料取得：清單（含狀態、在做什麼、三讀表決標記）、單場、影片、公報發言、段落目錄（meet_section）。
 * 全部即時向 LYAPI v2 查，沒有自己的資料庫。
 */
class MeetHelper
{
    const TYPE_ORDER = ['院會', '委員會', '聯席會議', '全院委員會', '公聽會', '黨團協商', '考察'];

    /** 篩選「在做什麼」的類別與順序（委員會、聯席會議的類別取自 會議屬性，見 ATTR_KIND） */
    const KINDS = ['院會', '審預算', '審法案', '業務報告質詢', '人事同意權', '程序委員會', '選舉召集委員', '公聽會', '考察', '其他', '院長主持', '委員主持'];

    /** 委員會、聯席會議的 會議屬性 → 篩選類別 */
    const ATTR_KIND = ['預算審查' => '審預算', '法案審查' => '審法案', '業務報告質詢' => '業務報告質詢', '人事審查' => '人事同意權', '程序委員會' => '程序委員會', '選舉召集委員' => '選舉召集委員', '公聽會' => '公聽會', '考察' => '考察', '其他' => '其他'];

    const STATUS_LABEL = [
        'gazette' => '公報定稿',
        'ai' => 'AI 轉錄稿',
        'processing' => 'AI 轉錄稿產生中',
        'scheduled' => '已排定',
        'novideo' => '沒有影片',
        'inspection' => '考察，沒有影片和逐字稿',
    ];

    /** 這幾種會議 James 還沒細分：沒有段落目錄 */
    const NO_SEG_TYPES = ['考察', '程序委員會', '全院委員談話會'];

    const MEET_FIELDS = ['會議代碼', '會議種類', '會議屬性', '日期', '會議標題', '會議資料', '委員會代號', '公報發言紀錄', '議事網資料', '三讀法案', '資料狀態', '機關', '公報會議資訊'];
    /** 列表用：不帶 議事網資料（院會一場的關係文書有上百件議案）和 公報發言紀錄（每份文件的事由與發言人），狀態看 資料狀態 就夠 */
    const LIST_FIELDS = ['會議代碼', '會議種類', '會議屬性', '日期', '會議標題', '會議資料', '委員會代號', '三讀法案', '資料狀態', '機關'];

    public static function defaultTerm()
    {
        return intval(getenv('DEFAULT_TERM') ?: 11);
    }

    /** 委員會代號 → 名稱 */
    public static function committees()
    {
        static $map = null;
        if (!is_null($map)) {
            return $map;
        }
        $map = [];
        try {
            $res = LYAPI::apiQuery('/committees?limit=100', '委員會清單');
            foreach ($res->committees ?? [] as $c) {
                $map[intval($c->委員會代號)] = $c->委員會名稱;
            }
        } catch (Exception $e) {
        }
        return $map;
    }

    /**
     * 某段日期的會議清單，每場附狀態、Full 影片、在做什麼、三讀表決標記。
     * @return array of stdClass（見 decorate()）
     */
    public static function listMeets($from, $to, $types = [])
    {
        $qs = LYAPI::qs([
            '日期:' => "{$from},{$to}",
            '會議種類' => $types,
            'limit' => 500,
            'sort' => '日期<',
            'output_fields' => self::LIST_FIELDS,
        ]);
        $res = LYAPI::apiQuery("/meets?{$qs}", "{$from}～{$to} 的會議");
        $meets = [];
        $need = [];
        foreach ($res->meets ?? [] as $m) {
            $o = self::decorate($m);
            $meets[] = $o;
            if (!$o->signals) {
                $need[] = $o;
            }
        }
        // 資料狀態（匯入端算好的訊號）還沒有的會議，退回老方法：查影片、公報發言、段落統計
        if ($need) {
            $fulls = self::fullVideosByMeet($from, $to);
            $with_speeches = self::meetsWithSpeeches($from, $to);
            foreach ($need as $o) {
                $o->fulls = $fulls[$o->id] ?? [];
                [$o->status, $o->status_label, $o->is_live] = self::status($o, $o->fulls);
                if ($o->status !== 'gazette' and isset($with_speeches[$o->id])) {
                    // 黨團協商的紀錄不經公報目錄（沒有 公報發言紀錄 欄位），但發言索引有
                    [$o->status, $o->status_label] = ['gazette', self::STATUS_LABEL['gazette']];
                }
            }
            self::attachSections($need, $from, $to);
        }
        return $meets;
    }

    /** 某一屆有會議的會期（LYAPI meets 依會期 agg），由小到大；一天查一次存在暫存目錄 */
    public static function termSessions($term)
    {
        $file = sys_get_temp_dir() . "/lymeet-term-sessions-{$term}.json";
        if (file_exists($file) and filemtime($file) > time() - 86400) {
            return json_decode(file_get_contents($file), true) ?: [];
        }
        $res = LYAPI::apiQuery('/meets?' . LYAPI::qs(['屆' => $term, 'limit' => 0, 'agg' => '會期']), "第 {$term} 屆的會期");
        $sessions = [];
        foreach ($res->aggs[0]->buckets ?? [] as $b) {
            if (intval($b->會期 ?? 0) > 0) {
                $sessions[] = intval($b->會期);
            }
        }
        sort($sessions);
        if ($sessions) {
            file_put_contents($file, json_encode($sessions));
        }
        return $sessions;
    }

    /**
     * 一個會期的所有會議（/meets?term=N&session=M）。一個會期最多四百多場，一次查完；
     * 沒有 資料狀態 的會議（第 7 屆以前）一樣退回老方法，影片、公報發言用屆、會期查（agg_size 500），段落用會議代碼查。
     */
    public static function listSession($term, $session)
    {
        $filter = ['屆' => $term, '會期' => $session];
        $res = LYAPI::apiQuery('/meets?' . LYAPI::qs($filter + ['limit' => 1000, 'sort' => '日期<', 'output_fields' => self::LIST_FIELDS]),
            "第 {$term} 屆第 {$session} 會期的會議");
        $meets = $need = [];
        foreach ($res->meets ?? [] as $m) {
            $o = self::decorate($m);
            $meets[] = $o;
            if (!$o->signals) {
                $need[] = $o;
            }
        }
        if ($need) {
            $fulls = self::fullVideosByMeet(null, null, $filter);
            $with_speeches = self::meetsWithSpeeches(null, null, $filter + ['agg_size' => 500]);
            foreach ($need as $o) {
                $o->fulls = $fulls[$o->id] ?? [];
                [$o->status, $o->status_label, $o->is_live] = self::status($o, $o->fulls);
                if ($o->status !== 'gazette' and isset($with_speeches[$o->id])) {
                    [$o->status, $o->status_label] = ['gazette', self::STATUS_LABEL['gazette']];
                }
            }
            self::attachSectionsByIds($need);
        }
        return $meets;
    }

    /**
     * 補上「在做什麼」（審預算：James 的預算審查名單＝meet_section 的切分器）、院會表決次數、有沒有段落目錄。
     * 用日期區間的 agg 一次查完；超過 100 個 bucket 時把區間對半再查。
     */
    public static function attachSections(array $meets, $from, $to)
    {
        $seg = self::sectionAgg(['日期:' => "{$from},{$to}"], '會議代碼,切分器');
        $votes = self::sectionAgg(['日期:' => "{$from},{$to}", '標籤' => '表決'], '會議代碼');
        $threads = self::sectionAgg(['日期:' => "{$from},{$to}", '標籤' => '三讀'], '會議代碼');
        self::applySectionAgg($meets, $seg, $votes, $threads);
    }

    /** 同上，但給一組會議代碼（搜尋結果、法律頁、立委頁的列表用） */
    public static function attachSectionsByIds(array $meets)
    {
        // 有 資料狀態 的會議在 decorate() 就算好了，不必再查
        $meets = array_values(array_filter($meets, fn($m) => empty($m->status_attached)));
        $ids = array_values(array_unique(array_map(fn($m) => $m->id, $meets)));
        if (!$ids) {
            return;
        }
        $seg = $votes = $threads = [];
        // 一批 60 場：會議代碼串在網址上，再多會超過伺服器的網址長度（414）
        foreach (array_chunk($ids, 60) as $chunk) {
            $seg = array_merge($seg, self::sectionAgg(['會議代碼' => $chunk, 'agg_size' => 300], '會議代碼,切分器'));
            // 會議代碼×標籤 一次拿到每場的表決、三讀段數
            foreach (self::sectionAgg(['會議代碼' => $chunk, 'agg_size' => 500], '會議代碼,標籤') as $b) {
                if (($b->標籤 ?? '') === '表決') {
                    $votes[] = $b;
                } elseif (($b->標籤 ?? '') === '三讀') {
                    $threads[] = $b;
                }
            }
        }
        self::applySectionAgg($meets, $seg, $votes, $threads);
    }

    protected static function applySectionAgg(array $meets, array $seg, array $votes, array $threads)
    {
        $segmenter = [];
        foreach ($seg as $b) {
            foreach ((array)$b->會議代碼 as $id) {
                $segmenter[$id] = $b->切分器 ?? '';
            }
        }
        $vote_n = [];
        foreach ($votes as $b) {
            foreach ((array)$b->會議代碼 as $id) {
                $vote_n[$id] = intval($b->count);
            }
        }
        $thread_n = [];
        foreach ($threads as $b) {
            foreach ((array)$b->會議代碼 as $id) {
                $thread_n[$id] = intval($b->count);
            }
        }
        foreach ($meets as $m) {
            $m->segmenter = $segmenter[$m->id] ?? null;
            $m->segmented = !is_null($m->segmenter);
            if ($m->type === '院會') {
                // 三讀 N 案：會議資料的三讀法案；表決 N 次：切分器標了「表決」的段
                $m->marks = [
                    '三讀' => count($m->third_reading) ?: ($thread_n[$m->id] ?? 0),
                    '表決' => $vote_n[$m->id] ?? 0,
                ];
            }
            $m->kinds = self::kindsOf($m);
        }
    }

    /** meet_section 的 agg；bucket 滿 100 時把日期區間對半再查，避免漏掉 */
    public static function sectionAgg(array $filter, $agg)
    {
        $qs = LYAPI::qs(array_merge($filter, ['limit' => 0, 'agg' => $agg]));
        try {
            $res = LYAPI::apiQuery("/meet_sections?{$qs}", '段落目錄的統計（' . $agg . '）');
        } catch (LYAPI_NotFound $e) {
            return [];
        }
        $buckets = (array)($res->aggs[0]->buckets ?? []);
        if (count($buckets) >= 100 and isset($filter['日期:'])) {
            [$from, $to] = explode(',', $filter['日期:']);
            if ($from < $to) {
                $mid = date('Y-m-d', intdiv(strtotime($from) + strtotime($to), 2));
                $mid2 = SiteHelper::addDays($mid, 1);
                if ($mid2 <= $to) {
                    $a = self::sectionAgg(array_merge($filter, ['日期:' => "{$from},{$mid}"]), $agg);
                    $b = self::sectionAgg(array_merge($filter, ['日期:' => "{$mid2},{$to}"]), $agg);
                    return array_merge($a, $b);
                }
            }
        }
        return $buckets;
    }

    /**
     * 這場「在做什麼」：委員會、聯席會議看 會議屬性（ATTR_KIND），切分器是「委員會預算審查」的也算審預算；
     * 全院委員會只有人事同意權（會議屬性）；院會、公聽會本身就是類別。黨團協商「誰主持」要 meet-json 的 host，資料還沒有。
     */
    public static function kindsOf($m)
    {
        if (in_array($m->type, ['委員會', '聯席會議'])) {
            $kinds = [];
            foreach ($m->attrs ?? [] as $a) {
                if (isset(self::ATTR_KIND[$a])) {
                    $kinds[self::ATTR_KIND[$a]] = true;
                }
            }
            if (($m->segmenter ?? '') === '委員會預算審查') {
                $kinds['審預算'] = true;
            }
            return array_keys($kinds);
        }
        if ($m->type === '全院委員會') {
            return in_array('人事審查', $m->attrs) ? ['人事同意權'] : [];
        }
        if (in_array($m->type, ['院會', '公聽會'])) {
            return [$m->type];
        }
        return [];
    }

    /** 有沒有段落目錄 */
    public static function isSeg($m)
    {
        if (in_array($m->type, self::NO_SEG_TYPES)) {
            return false;
        }
        if ($m->type === '全院委員會' and !$m->kinds) {
            return false;
        }
        return !empty($m->segmented);
    }

    /** 某段日期已有公報發言索引的會議代碼（agg 最多 100 個 bucket） */
    public static function meetsWithSpeeches($from, $to, array $filter = null)
    {
        // $filter（例：['屆' => 6, '會期' => 3, 'agg_size' => 500]）取代日期區間，一個會期的會議一次查完
        $qs = LYAPI::qs(($filter ?? ['日期:' => "{$from},{$to}"]) + ['limit' => 0, 'agg' => '會議代碼']);
        $res = LYAPI::speeches($qs, "{$from}～{$to} 已有公報發言的會議");
        $ids = [];
        foreach ($res->aggs[0]->buckets ?? [] as $b) {
            foreach ((array)$b->會議代碼 as $id) {
                $ids[$id] = intval($b->count);
            }
        }
        return $ids;
    }

    /** 某段日期所有 Full 影片，依會議代碼分組 */
    public static function fullVideosByMeet($from, $to, array $filter = null)
    {
        $qs = LYAPI::qs(($filter ?? ['日期:' => "{$from},{$to}"]) + [
            '影片種類' => 'Full',
            'limit' => 1000,
            'output_fields' => ['IVOD_ID', 'IVOD_URL', '會議資料', '支援功能', '日期', '開始時間', '結束時間', '影片長度', 'video_url'],
        ]);
        $res = LYAPI::apiQuery("/ivods?{$qs}", "{$from}～{$to} 的完整會議影片");
        $by_meet = [];
        foreach ($res->ivods ?? [] as $v) {
            $mid = $v->會議資料->會議代碼 ?? null;
            if ($mid) {
                $by_meet[$mid][] = $v;
            }
        }
        return $by_meet;
    }

    /** 清單依日期展開（跨日的會議每一天都列） */
    public static function groupByDay(array $meets, $from, $to)
    {
        $days = [];
        foreach ($meets as $m) {
            foreach ($m->dates as $d) {
                // 提早散會沒開的日子不列
                if ($d < $from or $d > $to or in_array($d, $m->not_held ?? [], true)) {
                    continue;
                }
                $days[$d][] = $m;
            }
        }
        ksort($days);
        foreach ($days as $d => &$list) {
            usort($list, function($a, $b) {
                $ta = array_search($a->type, self::TYPE_ORDER);
                $tb = array_search($b->type, self::TYPE_ORDER);
                if ($ta !== $tb) {
                    return $ta <=> $tb;
                }
                return strcmp($a->start_time ?? '', $b->start_time ?? '');
            });
        }
        return $days;
    }

    /** 把 API 的 meet 物件整理成 view 好用的樣子 */
    public static function decorate($m, array $fulls = [])
    {
        $o = new StdClass;
        $o->id = $m->會議代碼;
        $o->type = $m->會議種類 ?? '';
        $o->attrs = (array)($m->會議屬性 ?? []);
        $o->dates = array_values(array_unique((array)($m->日期 ?? [])));
        sort($o->dates);
        $o->date = $o->dates[0] ?? '';
        $o->term = $m->屆 ?? null;
        $o->session = $m->會期 ?? null;
        $md = (array)($m->會議資料 ?? []);
        $md0 = $md[0] ?? null;
        $o->title = self::title($m);
        $o->subject = trim(str_replace("\r", '', $md0->會議事由 ?? ''));
        $o->unit = trim($md0->會議單位 ?? '');
        $o->start_time = $md0->開始時間 ?? null;
        $o->end_time = $md0->結束時間 ?? null;
        $o->room = $md0->會議地點 ?? null;
        $o->chair = trim(preg_replace('#委員$#u', '', $md0->委員會召集委員 ?? ''));
        // 公報會議紀錄開頭解析出的時間、地點、議程、與會人員（每份公報文件一筆）；只留有內容的
        $o->gheader = array_values(array_filter((array)($m->公報會議資訊 ?? []), fn($h) => !empty($h->時間) or !empty($h->議程) or !empty($h->與會人員)));
        $o->ppg_url = $md0->ppg_url ?? null;
        // 多天會議每天在議事網是不同的 meetingNo，事由也可能不同：依日期留一份
        $o->by_day = [];
        foreach ($md as $d) {
            if (!empty($d->日期) and !isset($o->by_day[$d->日期])) {
                $o->by_day[$d->日期] = ['ppg_url' => $d->ppg_url ?? null, 'subject' => trim(str_replace("\r", '', $d->會議事由 ?? ''))];
            }
        }
        $committees = self::committees();
        $o->committees = [];
        foreach ((array)($m->委員會代號 ?? []) as $i => $cid) {
            $o->committees[] = ((array)($m->{'委員會代號:str'} ?? []))[$i] ?? ($committees[intval($cid)] ?? "委員會 {$cid}");
        }
        if ($o->unit === '' and $o->committees) {
            $o->unit = implode('、', $o->committees);
        }
        $o->agencies = (array)($m->機關 ?? []);
        $o->gazette_records = (array)($m->公報發言紀錄 ?? []);
        $o->third_reading = (array)($m->三讀法案 ?? []);
        // 匯入端算好的狀態訊號（enrich-signals.php）：有就不必再查 ivod、speech、meet_section
        $o->signals = isset($m->資料狀態->更新時間) ? $m->資料狀態 : null;
        // 排定好幾天的會議提早散會，後面的日子沒開（LYAPI 依議事錄或 AI 逐字稿主席宣布散會判斷）
        $o->not_held = array_values(array_intersect($o->dates, (array)($o->signals->未開會日期 ?? [])));
        $held = (array)($o->signals->實際開會日期 ?? []);
        $o->adjourned_on = ($o->not_held and $held) ? max($held) : null;
        $o->held_source = $o->not_held ? ($o->signals->開會日期依據 ?? '') : '';
        $o->bills = [];
        $o->docs = [];
        $o->ivod_links = [];
        foreach ((array)($m->議事網資料 ?? []) as $pp) {
            foreach ((array)($pp->關係文書->議案 ?? []) as $bill) {
                $o->bills[$bill->議案編號 ?? ($bill->標題 ?? '')] = $bill;
            }
            foreach ((array)($pp->附件 ?? []) as $att) {
                // 本站沒有收錄開會通知單（2026-11-03 Claire）
                if (!empty($att->連結) and strpos($att->標題 ?? '', '開會通知單') === false) {
                    $o->docs[$att->連結] = ['title' => $att->標題 ?: basename($att->連結), 'url' => $att->連結, 'type' => strtoupper($att->格式 ?? '')];
                }
            }
            foreach ((array)($pp->連結 ?? []) as $link) {
                if (($link->類型 ?? '') === 'video' and !empty($link->連結)) {
                    $o->ivod_links[] = $link->連結;
                }
            }
        }
        $o->bills = array_values($o->bills);
        $o->docs = array_values($o->docs);
        usort($fulls, fn($a, $b) => strcmp($a->開始時間 ?? '', $b->開始時間 ?? ''));
        $o->fulls = $fulls;
        [$o->status, $o->status_label, $o->is_live] = self::status($o, $fulls);
        $o->segmenter = null;
        $o->segmented = false;
        $o->marks = [];
        if ($o->signals) {
            $segs = (array)($o->signals->切分器 ?? []);
            $o->segmenter = in_array('委員會預算審查', $segs) ? '委員會預算審查' : ($segs[0] ?? null);
            $o->segmented = count($segs) > 0;
            if ($o->type === '院會') {
                $o->marks = [
                    '三讀' => count($o->third_reading) ?: intval($o->signals->三讀段數 ?? 0),
                    '表決' => intval($o->signals->表決段數 ?? 0),
                ];
            }
            $o->status_attached = true;
        }
        $o->kinds = self::kindsOf($o);
        $o->raw = $m;
        return $o;
    }

    public static function title($m)
    {
        $title = trim($m->會議標題 ?? ($m->name ?? ''));
        $type = $m->會議種類 ?? '';
        $title = preg_replace('#\s+#u', ' ', $title);
        if ($type === '黨團協商' and (!$title or $title === '立法院朝野黨團協商')) {
            // 黨團協商的標題是通用的，改取事由
            $content = trim(((array)($m->會議資料 ?? []))[0]->會議事由 ?? '');
            $content = preg_replace('#^一、#u', '', preg_replace('#\s+#u', ' ', $content));
            if ($content !== '') {
                $title = '朝野黨團協商：' . mb_substr($content, 0, 40) . (mb_strlen($content) > 40 ? '…' : '');
            }
        }
        if (in_array($type, ['公聽會', '考察']) and mb_strlen($title) > 70) {
            $title = mb_substr($title, 0, 68) . '…';
        }
        return $title ?: $m->會議代碼;
    }

    /**
     * 狀態：一個會議只有一個狀態，系統依日期和資料自動判斷。
     * 公報定稿 > AI 轉錄稿 > AI 轉錄稿產生中（有影片沒逐字稿，或今天已開始） > 已排定 > 沒有影片。
     * @return [status, label, is_live]
     */
    public static function status($o, array $fulls)
    {
        // 考察在外地，不開議事轉播、沒有公報紀錄，不算直播、也沒有會議頁
        if (($o->type ?? '') === '考察') {
            return ['inspection', self::STATUS_LABEL['inspection'], false];
        }
        $sig = $o->signals ?? null;
        // 有 資料狀態 就只看「公報發言真的匯入了」；公報發言紀錄 只代表公報目錄或發言索引提到這場，
        // 文件可能還沒匯入（例：修憲委員會公聽會，開放資料的公報目錄沒收，發言索引是空的）
        if ($sig ? !empty($sig->有公報發言) : (bool)$o->gazette_records) {
            return ['gazette', self::STATUS_LABEL['gazette'], false];
        }
        if ($sig and !empty($sig->有AI逐字稿)) {
            return ['ai', self::STATUS_LABEL['ai'], false];
        }
        foreach ($fulls as $f) {
            if (in_array('ai-transcript', (array)($f->支援功能 ?? []))) {
                return ['ai', self::STATUS_LABEL['ai'], false];
            }
        }
        $now = date('Y-m-d\TH:i:s');
        $today = date('Y-m-d');
        // 提早散會沒開的日子不算：不會因為今天排了就顯示開會中
        $dates = array_values(array_diff($o->dates, $o->not_held ?? []));
        if ($fulls or ($sig and count((array)($sig->完整影片 ?? [])))) {
            return ['processing', self::STATUS_LABEL['processing'], false];
        }
        if (in_array($today, $dates)) {
            // 今天的會議：開始時間到了就算開會中（直播中要看 IVOD 的直播狀態，資料還沒有，先用時間近似）
            $start = $o->start_time ? substr($o->start_time, 0, 19) : "{$today}T09:00:00";
            $end = $o->end_time ? substr($o->end_time, 0, 19) : "{$today}T23:59:59";
            if ($now >= $start) {
                return ['processing', self::STATUS_LABEL['processing'], $now <= $end];
            }
            return ['scheduled', self::STATUS_LABEL['scheduled'], false];
        }
        $last = $dates ? max($dates) : null;
        if (!$last or $last > $today or $last >= date('Y-m-d', strtotime('-3 days'))) {
            return ['scheduled', self::STATUS_LABEL['scheduled'], false];
        }
        return ['novideo', self::STATUS_LABEL['novideo'], false];
    }

    /** 提早散會沒開的那天要顯示的說明：本次會議已於 115 年 12 月 16 日散會，12 月 17 日沒有開會 */
    public static function notHeldMessage($o, $day)
    {
        if (!$o->adjourned_on or !in_array($day, $o->not_held, true)) {
            return null;
        }
        $ymd = fn($d) => sprintf('%d 年 %d 月 %d 日', intval(substr($d, 0, 4)) - 1911, intval(substr($d, 5, 2)), intval(substr($d, 8, 2)));
        $md = fn($d) => sprintf('%d 月 %d 日', intval(substr($d, 5, 2)), intval(substr($d, 8, 2)));
        return [
            'title' => '本次會議已於 ' . $ymd($o->adjourned_on) . '散會，' . $md($day) . '沒有開會',
            'note' => $o->held_source === '議事錄' ? '依立法院議事錄記載的開會時間' : '依 AI 轉錄稿中主席宣布散會判斷，議事錄出版後以議事錄為準',
        ];
    }

    /** 單場會議（找不到丟 LYAPI_NotFound） */
    public static function getMeet($id)
    {
        $m = null;
        // 聯席會議的代碼含逗號（聯席會議-11-6-26,19-2），v2 的單筆 endpoint 會把逗號當多個 id 而失敗，改用清單查
        if (strpos($id, ',') === false) {
            try {
                $res = LYAPI::apiQuery(LYAPI::path(['meet', $id]), "會議 {$id}");
                $m = $res->data ?? $res;
            } catch (LYAPI_NotFound $e) {
            }
        }
        if (empty($m->會議代碼)) {
            $qs = LYAPI::qs(['會議代碼' => $id, 'limit' => 1]);
            $res = LYAPI::apiQuery("/meets?{$qs}", "會議 {$id}");
            $m = $res->meets[0] ?? null;
        }
        if (empty($m->會議代碼)) {
            throw new LYAPI_NotFound("meet {$id}");
        }
        [$fulls] = self::getIvods($id);
        return self::decorate($m, $fulls);
    }

    /** 一次抓多場會議（搜尋結果、法律頁用），回 [id => decorated] */
    public static function getMeets(array $ids)
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $meets = [];
        foreach (array_chunk($ids, 100) as $chunk) {
            $qs = LYAPI::qs(['會議代碼' => $chunk, 'limit' => count($chunk), 'output_fields' => self::LIST_FIELDS]);
            $res = LYAPI::apiQuery("/meets?{$qs}", '多場會議的資料');
            foreach ($res->meets ?? [] as $m) {
                $meets[$m->會議代碼] = self::decorate($m);
            }
        }
        if ($meets) {
            self::attachStatus($meets);
        }
        return $meets;
    }

    /** 補上影片、公報發言、段落統計算出的狀態（decorate() 之後、沒有日期區間時用） */
    public static function attachStatus(array $meets)
    {
        $meets = array_filter($meets, fn($m) => empty($m->status_attached));
        if (!$meets) {
            return;
        }
        self::attachVideoStatus($meets);
        self::attachSectionsByIds(array_values($meets));
        foreach ($meets as $m) {
            $m->status_attached = true;
        }
    }

    /** 沒有日期區間時，用會議代碼補 Full 影片與發言索引，算出狀態 */
    protected static function attachVideoStatus(array $meets)
    {
        $ids = array_keys($meets);
        $fulls = [];
        $with_speeches = [];
        foreach (array_chunk($ids, 60) as $chunk) {
            $qs = LYAPI::qs(['會議資料.會議代碼' => $chunk, '影片種類' => 'Full', 'limit' => 1000, 'output_fields' => ['IVOD_ID', 'IVOD_URL', '會議資料', '支援功能', '日期', '開始時間', '結束時間', '影片長度', 'video_url']]);
            $res = LYAPI::apiQuery("/ivods?{$qs}", '多場會議的完整影片');
            foreach ($res->ivods ?? [] as $v) {
                $mid = $v->會議資料->會議代碼 ?? null;
                if ($mid) {
                    $fulls[$mid][] = $v;
                }
            }
            $qs = LYAPI::qs(['會議代碼' => $chunk, 'limit' => 0, 'agg' => '會議代碼', 'agg_size' => 200]);
            $r = LYAPI::speeches($qs, '多場會議有沒有公報發言');
            foreach ($r->aggs[0]->buckets ?? [] as $b) {
                foreach ((array)$b->會議代碼 as $id) {
                    $with_speeches[$id] = true;
                }
            }
        }
        foreach ($meets as $id => $m) {
            $m->fulls = $fulls[$id] ?? [];
            usort($m->fulls, fn($a, $b) => strcmp($a->開始時間 ?? '', $b->開始時間 ?? ''));
            [$m->status, $m->status_label, $m->is_live] = self::status($m, $m->fulls);
            if ($m->status !== 'gazette' and isset($with_speeches[$id])) {
                [$m->status, $m->status_label] = ['gazette', self::STATUS_LABEL['gazette']];
            }
        }
    }

    /** @return [fulls, clips]，都依開始時間排序 */
    public static function getIvods($meet_id)
    {
        $qs = LYAPI::qs(['會議資料.會議代碼' => $meet_id, 'limit' => 500, 'output_fields' => ['IVOD_ID', 'IVOD_URL', '會議資料', '影片種類', '支援功能', '日期', '開始時間', '結束時間', '影片長度', '委員名稱', 'video_url']]);
        $res = LYAPI::apiQuery("/ivods?{$qs}", "會議 {$meet_id} 的影片");
        $fulls = [];
        $clips = [];
        foreach ($res->ivods ?? [] as $v) {
            if (($v->影片種類 ?? '') === 'Full') {
                $fulls[] = $v;
            } else {
                $clips[] = $v;
            }
        }
        $by_start = fn($a, $b) => strcmp($a->開始時間 ?? '', $b->開始時間 ?? '');
        usort($fulls, $by_start);
        usort($clips, $by_start);
        return [$fulls, $clips];
    }

    /** 單支影片（含 AI 逐字稿） */
    public static function getIvod($ivod_id)
    {
        $res = LYAPI::apiQuery(LYAPI::path(['ivod', $ivod_id]), "影片 {$ivod_id}（含 AI 逐字稿）");
        return $res->data ?? $res;
    }

    /**
     * ly.govapi.tw 的 IVOD 畫面分析發布在 lydata 的成品（ivod-frames/{影片}/{name}.json）；
     * 新影片分析完才會有檔案，沒有的話 30 分鐘後再試。
     */
    protected static function ivodFramesJson($ivod_id, $name, $desc)
    {
        $ivod_id = intval($ivod_id);
        $file = sys_get_temp_dir() . "/lymeet-ivod-{$name}-v3-{$ivod_id}.json";
        if (file_exists($file) and filemtime($file) > time() - 1800) {
            return json_decode(file_get_contents($file), true) ?: [];
        }
        $url = "https://lydata.ronny-s3.click/ivod-frames/{$ivod_id}/{$name}.json";
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => 'lymeet.openfun.app (' . ($_SERVER['HTTP_HOST'] ?? 'cli') . ')']);
        $start = microtime(true);
        $res = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        LYAPI::addLog($url, "影片 {$ivod_id} 的{$desc}", sprintf('%.2fs', microtime(true) - $start));
        $json = $code == 200 ? (json_decode($res, true) ?: []) : [];
        @file_put_contents($file, json_encode($json));
        return $json;
    }

    /**
     * 影片裡播過的投影片（試作）：slides.json，
     * 回傳 [['from' => 影片秒數, 'to' => 影片秒數, 'url' => 原圖, 'thumb' => 縮圖, 'width' => 寬, 'height' => 高], ...]，
     * 依 from 排序；還沒分析的影片回傳 []。
     */
    public static function ivodSlides($ivod_id)
    {
        $out = [];
        foreach (self::ivodFramesJson($ivod_id, 'slides', '投影片')['slides'] ?? [] as $s) {
            if (isset($s['from'], $s['url'])) {
                $out[] = ['from' => intval($s['from']), 'to' => intval($s['to'] ?? $s['from']), 'url' => $s['url'],
                    'thumb' => $s['thumb'] ?? $s['url'], 'width' => intval($s['width'] ?? 0), 'height' => intval($s['height'] ?? 0)];
            }
        }
        usort($out, fn($a, $b) => $a['from'] <=> $b['from']);
        return $out;
    }

    /**
     * 影片裡的議場表決螢幕（院會記名表決的計票畫面）：votes.json，一次表決一筆，
     * 回傳 [['from' => 影片秒數, 'to' => 影片秒數, '贊成' => N, '反對' => N, '棄權' => N,
     *        'pages' => [['sec' => 影片秒數, 'url' => 原圖, 'thumb' => 縮圖, 'width' => 寬, 'height' => 高], ...]], ...]，依 from 排序。
     * 票數是畫面分析依座位格顏色數的（院會-11-6-8 的 16 次跟公報相同），有公報時以公報為準。
     */
    public static function ivodVotes($ivod_id)
    {
        $out = [];
        foreach (self::ivodFramesJson($ivod_id, 'votes', '表決螢幕')['votes'] ?? [] as $v) {
            if (!isset($v['from']) or empty($v['pages'])) {
                continue;
            }
            $pages = [];
            foreach ($v['pages'] as $p) {
                if (isset($p['url'])) {
                    $pages[] = ['sec' => intval($p['sec'] ?? $v['to']), 'url' => $p['url'], 'thumb' => $p['thumb'] ?? $p['url'],
                        'width' => intval($p['width'] ?? 0), 'height' => intval($p['height'] ?? 0)];
                }
            }
            if ($pages) {
                $out[] = ['from' => intval($v['from']), 'to' => intval($v['to'] ?? $v['from']), '贊成' => intval($v['贊成'] ?? 0),
                    '反對' => intval($v['反對'] ?? 0), '棄權' => intval($v['棄權'] ?? 0), 'pages' => $pages];
            }
        }
        usort($out, fn($a, $b) => $a['from'] <=> $b['from']);
        return $out;
    }

    /** 這場會議有哪些公報文件（文件編號 → 筆數），依文件編號排序（公報編號遞增大致就是時間順序） */
    public static function gazetteDocs($meet_id, $date = null)
    {
        $qs = LYAPI::qs(['會議代碼' => $meet_id, '日期' => $date, 'limit' => 0, 'agg' => '文件編號']);
        $res = LYAPI::speeches($qs, "會議 {$meet_id}" . ($date ? " {$date}" : '') . " 的公報文件清單");
        $docs = [];
        foreach ($res->aggs[0]->buckets ?? [] as $b) {
            $docs[$b->文件編號] = intval($b->count);
        }
        ksort($docs);
        return $docs;
    }

    /** 一份公報文件的發言（院會一場常有二十幾份文件、上萬筆，所以會議頁一次只顯示一份） */
    public static function gazetteSpeeches($meet_id, $doc_id)
    {
        $qs = LYAPI::qs([
            '文件編號' => $doc_id,
            '會議代碼' => $meet_id,
            'limit' => 10000,
            'sort' => '順序<',
            'output_fields' => ['發言編號', '文件編號', '公報編號', '日期', '順序', '區塊種類', '段落', '發言者', '發言者身分', '發言者職稱', '發言者機關', '質詢輪次', '質詢輪次委員', '內文', '發言時間', '時間來源', '影片', '公報起始頁', '公報結束頁', '來源網址', 'PDF檔名', 'PDF起始頁', 'pdf_file', 'pdf_page', '圖片', '段落行號', '議程項目'],
        ]);
        $r = LYAPI::speeches($qs, "公報文件 {$doc_id} 的發言");
        return (array)($r->speeches ?? []);
    }

    /** 整場會議的公報發言（所有文件，依文件編號、順序）；清掉誤切的附件之後一場大多幾百則，會議頁一次顯示整場 */
    public static function gazetteMeetSpeeches($meet_id, $date = null)
    {
        $qs = LYAPI::qs([
            '會議代碼' => $meet_id,
            '日期' => $date,
            'limit' => 10000,
            'sort' => ['文件編號<', '順序<'],
            'output_fields' => ['發言編號', '文件編號', '公報編號', '日期', '順序', '區塊種類', '段落', '發言者', '發言者身分', '發言者職稱', '發言者機關', '質詢輪次', '質詢輪次委員', '內文', '發言時間', '時間來源', '影片', '公報起始頁', '公報結束頁', '來源網址', 'PDF檔名', 'PDF起始頁', 'pdf_file', 'pdf_page', '圖片', '段落行號', '議程項目'],
        ]);
        $r = LYAPI::speeches($qs, "會議 {$meet_id}" . ($date ? " {$date}" : '') . " 的公報發言");
        return (array)($r->speeches ?? []);
    }

    /** 一則發言（發言編號＝{文件編號}-{順序 4 位}），長附件展開時才抓全文 */
    public static function gazetteSpeech($speech_id)
    {
        if (!preg_match('#^(.+)-(\d{4})$#', $speech_id, $m)) {
            return null;
        }
        $qs = LYAPI::qs(['文件編號' => $m[1], '順序' => intval($m[2]), 'limit' => 1, 'output_fields' => ['發言編號', '內文']]);
        $r = LYAPI::speeches($qs, "發言 {$speech_id}");
        return $r->speeches[0] ?? null;
    }

    /** 這場會議的段落（單元 → 段），來自 LYAPI 的 meet_section（James 的切分器）。還沒切分回空陣列 */
    public static function meetSections($meet_id)
    {
        $qs = LYAPI::qs([
            '會議代碼' => $meet_id,
            'limit' => 1000,
            'sort' => ['單元序<', '段序<'],
            'output_fields' => ['段落編號', '切分器', '單元序', '單元名稱', '單元種類', '單元日期', '單元標籤', '段序', '段類型', '段名', '標籤', '段種類', '表決', '文件編號', '發言起', '發言迄', '發言數', '發言者', '摘句', '日期'],
        ]);
        try {
            $res = LYAPI::apiQuery("/meet_sections?{$qs}", "會議 {$meet_id} 的段落目錄");
        } catch (LYAPI_NotFound $e) {
            return [];
        }
        return (array)($res->meet_sections ?? []);
    }

    /**
     * 這場會議有哪些 AI 逐字稿版本（LYAPI /meet_ai_transcripts：原始、規則層、LLM 整理…，開發中用來比較）。
     * 端點還沒部署或沒有資料都回空陣列。
     */
    public static function aiVersions($meet_id)
    {
        $qs = LYAPI::qs(['會議代碼' => $meet_id, 'limit' => 100, 'output_fields' => ['編號', '版本', '版本說明', '日期', '逐字稿段數', '段落數', '更新時間', '處理統計']]);
        try {
            $res = LYAPI::apiQuery("/meet_ai_transcripts?{$qs}", "會議 {$meet_id} 的 AI 逐字稿版本");
        } catch (Exception $e) {
            return [];
        }
        $out = [];
        foreach ((array)($res->meet_ai_transcripts ?? []) as $v) {
            $out[$v->版本] = $v;
        }
        ksort($out);
        return $out;
    }

    /**
     * 版本列上要給人看的 AI 版本（測試階段只留兩個，2026-12-14 Ronny）：
     *   AI轉錄＝原始-N（whisper 原文不套規則，同一場多支影片依時間接起來）
     *   AI修正＝最新的終結版-N（LLM 整理，盡量接近公報、有段落）
     * 同一類取編號最大的。其他版本（規則層…）不列，但 ?ver= 直接帶還是可以看。回傳 [顯示名稱 => 版本資料]
     */
    public static function displayAiVersions(array $versions)
    {
        $pick = [];
        foreach ($versions as $vn => $v) {
            if (preg_match('#^(原始|終結版)-(\d+)$#u', $vn, $m)) {
                $label = $m[1] === '原始' ? 'AI轉錄' : 'AI修正';
                if (!isset($pick[$label]) or intval($m[2]) > $pick[$label][0]) {
                    $pick[$label] = [intval($m[2]), $v];
                }
            }
        }
        $out = [];
        foreach (['AI轉錄', 'AI修正'] as $label) {
            if (isset($pick[$label])) {
                $out[$label] = $pick[$label][1];
            }
        }
        return $out;
    }

    /**
     * 一個 AI 逐字稿版本 → 跟公報發言同形狀的 blocks 與段落，讓會議頁用公報版的同一套畫法（段落目錄、議程時間軸）。
     * 發言編號（頁面錨點、分享連結）＝ai-{IVOD_ID}-{影片秒數}，跟 AI 轉錄版（view=ai）同一套：
     * 切分或 LLM 整理改了、段落序號跟著變，用影片時間定位的連結還是指到同一句（2026-12-16 起，舊的 #{文件編號}-{順序} 失效）。
     * 同一秒有兩則時加 -2、-3。段落（段落目錄）的起點另記 錨點／錨點們（發言起～發言迄對應的新編號）。$day 有給就只留那天。
     */
    public static function aiVersion($meet_id, $version, $day = null)
    {
        $res = LYAPI::apiQuery('/meet_ai_transcript/' . rawurlencode("{$meet_id}|{$version}"), "會議 {$meet_id} 的 AI 逐字稿（{$version}）");
        $d = $res->data ?? null;
        if (!$d) {
            return null;
        }
        $blocks = [];
        $docs = [];
        $map = [];     // {文件編號}-{順序} → ai-{IVOD_ID}-{秒數}
        $used = [];
        foreach ((array)($d->逐字稿 ?? []) as $p) {
            if ($day and ($p->日期 ?? '') !== $day) {
                continue;
            }
            $raw = trim((string)($p->發言者 ?? ''));
            $title = null;
            if ($raw === '主席') {
                [$name, $role] = ['主席', '主席'];
            } elseif (TranscriptHelper::roleOf($raw) === '委員') {
                // 「王委員正旭」「鄭天財Sra Kacaw委員」（原住民族立委的族名）
                [$name, $role] = [TranscriptHelper::cleanName($raw), '委員'];
            } elseif ($raw === '在場人員' or $raw === '') {
                [$name, $role] = [$raw ?: '在場人員', '其他'];
            } else {
                [$name, $role] = [$raw, '官員'];
            }
            $lc = $p->文件編號;
            $docs[$lc] = ($docs[$lc] ?? 0) + 1;
            $key = 'ai-' . intval($p->IVOD_ID ?? 0) . '-' . intval($p->開始秒數 ?? 0);
            $used[$key] = ($used[$key] ?? 0) + 1;
            if ($used[$key] > 1) {
                $key .= '-' . $used[$key];
            }
            $map[sprintf('%s-%04d', $lc, intval($p->順序))] = $key;
            $blocks[] = (object)[
                '發言編號' => $key,
                '文件編號' => $lc,
                '日期' => $p->日期 ?? null,
                '順序' => intval($p->順序),
                '區塊種類' => '發言',
                '發言者' => $name,
                '發言者身分' => $role,
                '發言者職稱' => $title,
                '內文' => (string)($p->內容 ?? ''),
                '影片' => (object)['IVOD_ID' => $p->IVOD_ID ?? null, '秒數' => $p->開始秒數 ?? 0],
                '時間來源' => 'ai-transcript',
            ];
        }
        $sections = array_values(array_filter((array)($d->段落 ?? []), fn($s) => !$day or ($s->日期 ?? '') === $day));
        foreach ($sections as $i => $s) {
            $s = clone $s;
            if (isset($s->發言起) and !empty($s->文件編號)) {
                $s->錨點 = $map[sprintf('%s-%04d', $s->文件編號, intval($s->發言起))] ?? null;
                $s->錨點們 = [];
                $end = isset($s->發言迄) ? intval($s->發言迄) : intval($s->發言起) + 50;
                for ($q = intval($s->發言起); $q <= $end; $q ++) {
                    if (isset($map[$k = sprintf('%s-%04d', $s->文件編號, $q)])) {
                        $s->錨點們[] = $map[$k];
                    }
                }
            }
            $sections[$i] = $s;
        }
        return ['meta' => $d, 'blocks' => $blocks, 'docs' => $docs, 'sections' => $sections];
    }

    /** 段的錨點：段起始那則發言的發言編號（{文件編號}-{順序 4 位}），對不到發言的段回 null */
    public static function sectionAnchor($s)
    {
        if (property_exists($s, '錨點')) {
            return $s->錨點;    // AI 版本：ai-{IVOD_ID}-{秒數}（aiVersion）
        }
        if (!isset($s->發言起) or empty($s->文件編號)) {
            return null;
        }
        return sprintf('%s-%04d', $s->文件編號, intval($s->發言起));
    }

    /**
     * 把 meet_section 整理成單元 → 段的結構（畫段落目錄、議程時間軸、逐字稿裡的段標題）。
     * 單元依日期與時間排（James 的資料照單元種類排，跨好幾天的會議會倒序；2026-11-22 Claire：段落目錄要對照影片時間）。
     * 同一段跨好幾份文件時只列一次（目前文件裡有的那份優先）。
     * $doc_id：頁面上有載入的文件編號（一份，或整場的陣列）
     */
    public static function sectionUnits(array $sections, $meet_id, $doc_id, array $times = [])
    {
        $loaded = (array)$doc_id;
        $units = [];
        foreach ($sections as $s) {
            $no = intval($s->單元序);
            $sec_no = intval($s->段序);
            if (!isset($units[$no])) {
                $units[$no] = [
                    'no' => $no,
                    'label' => trim((string)$s->單元名稱),
                    'kind' => $s->單元種類 ?? '',
                    'dates' => array_values(array_filter((array)($s->單元日期 ?? []))),
                    'tags' => (array)($s->單元標籤 ?? []),
                    'items' => [],
                ];
            }
            $anchor = self::sectionAnchor($s);
            $here = in_array($s->文件編號 ?? null, $loaded, true);
            $href = null;
            if ($anchor) {
                $href = $here ? "#{$anchor}" : '/meet/' . rawurlencode($meet_id) . '?doc=' . rawurlencode($s->文件編號) . "#{$anchor}";
            }
            if (isset($units[$no]['items'][$sec_no])) {
                if ($here and !$units[$no]['items'][$sec_no]['here'] and $href) {
                    $units[$no]['items'][$sec_no]['href'] = $href;
                    $units[$no]['items'][$sec_no]['anchor'] = $anchor;
                    $units[$no]['items'][$sec_no]['doc'] = $s->文件編號;
                    $units[$no]['items'][$sec_no]['here'] = true;
                }
                continue;
            }
            $kind = $s->段種類 ?? 'person';
            $t = $anchor ? ($times[$anchor] ?? null) : null;
            if (!$t and $here and isset($s->發言起)) {
                // 段起頭那則沒有影片時間（紀錄文字、宣讀）時，往後找這段裡第一則有時間的發言
                $end = isset($s->發言迄) ? intval($s->發言迄) : intval($s->發言起) + 50;
                $keys = isset($s->錨點們) ? $s->錨點們 : array_map(fn($q) => sprintf('%s-%04d', $s->文件編號, $q), range(intval($s->發言起), $end));
                foreach ($keys as $k) {
                    if (isset($times[$k])) {
                        $t = $times[$k];
                        break;
                    }
                }
            }
            $units[$no]['items'][$sec_no] = [
                'no' => $sec_no,
                'type' => $s->段類型 ?? '',
                'label' => trim((string)$s->段名),
                'kind' => $kind,
                'tags' => (array)($s->標籤 ?? []),
                'vote' => $s->表決 ?? null,
                'anchor' => $anchor,
                'doc' => $s->文件編號 ?? null,
                'here' => $here,
                'href' => $href,
                'start' => $t['start'] ?? null,
                'end' => $t['end'] ?? null,
                'estimated' => $t['estimated'] ?? true,
                'ivod' => $t['ivod'] ?? null,
                'speakers' => (array)($s->發言者 ?? []),
                'sample' => $s->摘句 ?? '',
                'attachment' => ($kind === 'attachment' or !isset($s->發言起)),
            ];
        }
        foreach ($units as &$u) {
            $u['items'] = array_values($u['items']);
        }
        unset($u);
        $units = array_values($units);
        // 單元照開會時間排：有日期的依第一天，沒有日期的排最後；同一天保留原順序
        usort($units, function($a, $b) {
            $da = $a['dates'] ? min($a['dates']) : '9999';
            $db = $b['dates'] ? min($b['dates']) : '9999';
            if ($da !== $db) {
                return strcmp($da, $db);
            }
            return $a['no'] <=> $b['no'];
        });
        return $units;
    }

    /** 內插的發言夾在相距這麼多秒以內的兩個實際時間點之間，就當成準的 */
    const SURE_GAP = 60;

    /**
     * 目前文件裡各則發言的影片時間：發言編號 → ['start' => 秒數(影片內), 'ivod' => id, 'estimated' => bool, 'iso' => 真實時間]
     */
    public static function speechTimes(array $blocks)
    {
        $times = [];
        foreach ($blocks as $b) {
            if (empty($b->影片->IVOD_ID)) {
                continue;
            }
            $times[$b->發言編號] = [
                'start' => intval($b->影片->秒數 ?? 0),
                'ivod' => intval($b->影片->IVOD_ID),
                'estimated' => !in_array($b->時間來源 ?? '', ['clip', 'ai-transcript']),   // Clip 起點、AI 逐字稿對到的是實際時間
                'iso' => $b->發言時間 ?? null,
            ];
        }
        // 依字數內插的發言：前後兩個實際時間點（AI 逐字稿對到、Clip 起點）在同一支影片、相距不到 SURE_GAP 秒，
        // 誤差不會超過這個間隔，不標「約」（沒對到的多半是一來一往的短句，夾在對到的發言中間）
        $keys = array_keys($times);
        $prev = null;
        $prev_of = [];
        foreach ($keys as $k) {
            $prev_of[$k] = $prev;
            if (!$times[$k]['estimated']) {
                $prev = $k;
            }
        }
        $next = null;
        foreach (array_reverse($keys) as $k) {
            if (!$times[$k]['estimated']) {
                $next = $k;
                continue;
            }
            $p = $prev_of[$k];
            if ($p !== null and $next !== null and $times[$p]['ivod'] === $times[$next]['ivod']
                and $times[$next]['start'] - $times[$p]['start'] <= self::SURE_GAP) {
                $times[$k]['estimated'] = false;
            }
        }
        return $times;
    }

    /** 逐字稿裡要插段標題的位置：發言編號 → 這則發言起頭的單元與段（只看頁面上有載入的文件） */
    public static function sectionStarts(array $units, $doc_id)
    {
        $loaded = (array)$doc_id;
        $starts = [];
        foreach ($units as $u) {
            $single = (count($u['items']) === 1 and $u['items'][0]['label'] === $u['label']);
            foreach ($u['items'] as $it) {
                if (!in_array($it['doc'], $loaded, true) or !$it['anchor']) {
                    continue;
                }
                $starts[$it['anchor']][] = ['unit' => $u, 'item' => $it, 'show_label' => !$single];
            }
        }
        return $starts;
    }

    /** 宣讀內容收合區塊可以包進去的區塊：議事錄、附件等非發言的紀錄文字 */
    public static function isReadoutBlock($b)
    {
        $kind = $b->區塊種類 ?? '發言';
        return in_array($kind, ['議事錄', '附件']) or (!in_array($kind, ['發言', '主席程序', '宣讀表決', '標題']) and trim((string)($b->發言者 ?? '')) === '');
    }

    /**
     * 發言裡有「請議事人員宣讀…」：這句之後同一則的文字，加上後面接著的議事錄／附件，是宣讀的內容，收成一個區塊。
     * 回傳 [before, rest, title, chars, skip]；沒有宣讀或宣讀內容太短（120 字以下）回 null
     */
    public static function readoutSplit(array $blocks, $i, array $starts = [])
    {
        $text = (string)($blocks[$i]->內文 ?? '');
        $lines = explode("\n", $text);
        $cut = null;
        foreach ($lines as $li => $line) {
            if (mb_strlen($line) < 150 and preg_match('#請[^。，\n]{0,15}宣讀|^(宣讀|進行)[^。\n]{0,10}(議事錄|協商結論)|宣讀[^。，\n]{0,8}(議事錄|會議事錄|協商結論)#u', $line)) {
                $cut = $li;
            }
        }
        if (is_null($cut)) {
            return null;
        }
        $before = implode("\n", array_slice($lines, 0, $cut + 1));
        $rest = trim(implode("\n", array_slice($lines, $cut + 1)));
        $chars = mb_strlen($rest);
        $first = $rest;
        for ($j = $i + 1; $j < count($blocks); $j ++) {
            if (!empty($starts[$blocks[$j]->發言編號]) or !self::isReadoutBlock($blocks[$j]) or $blocks[$j]->文件編號 !== $blocks[$i]->文件編號) {
                break;
            }
            $chars += mb_strlen((string)($blocks[$j]->內文 ?? ''));
            if ($first === '') {
                $first = trim((string)($blocks[$j]->內文 ?? ''));
            }
        }
        if ($chars <= 120) {
            return null;
        }
        $title = trim(explode("\n", $first)[0]);
        if (mb_strlen($title) > 40) {
            $title = mb_substr($title, 0, 40) . '…';
        }
        // skip：rest 在原文裡從第幾個字開始（宣讀內容很長時，展開才用 /meet/{id}/speech/{發言編號}?skip= 抓）
        return ['before' => $before, 'rest' => $rest, 'title' => $title, 'chars' => $chars, 'skip' => mb_strlen($before) + 1];
    }

    /** 舊式目錄（沒有切分結果時用）：段落 → 單元，質詢輪次／表決 → 段 */
    public static function legacyUnits(array $blocks, array $times = [])
    {
        $units = [];
        $section = null;
        $turn = null;
        foreach ($blocks as $b) {
            $sec = trim((string)($b->段落 ?? ''));
            if ($sec !== '' and $sec !== $section) {
                $section = $sec;
                $turn = null;
                $units[] = ['no' => count($units) + 1, 'label' => $sec, 'kind' => '', 'dates' => [], 'tags' => [], 'items' => []];
            }
            if (!$units) {
                $units[] = ['no' => 1, 'label' => '', 'kind' => '', 'dates' => [], 'tags' => [], 'items' => []];
            }
            $item = null;
            if (!empty($b->質詢輪次委員) and ($b->質詢輪次 ?? null) !== $turn) {
                $turn = $b->質詢輪次;
                $item = ['label' => $b->質詢輪次委員, 'kind' => 'person', 'tags' => []];
            } elseif (($b->區塊種類 ?? '') === '宣讀表決') {
                $item = ['label' => '表決', 'kind' => 'case', 'tags' => ['表決']];
            }
            if ($item) {
                $t = $times[$b->發言編號] ?? null;
                $units[count($units) - 1]['items'][] = array_merge($item, [
                    'no' => count($units[count($units) - 1]['items']) + 1, 'type' => '', 'vote' => null, 'anchor' => $b->發言編號, 'doc' => $b->文件編號,
                    'here' => true, 'href' => '#' . $b->發言編號, 'start' => $t['start'] ?? null, 'end' => null, 'estimated' => $t['estimated'] ?? true, 'ivod' => $t['ivod'] ?? null,
                    'speakers' => [], 'sample' => '', 'attachment' => false,
                ]);
            }
        }
        return $units;
    }

    /**
     * 公報裡的記名表決（LYAPI /votes，名單已拆好）：只在這批發言有「宣讀表決」時才查。
     * 回傳「文件編號|行號」→ 表決；發言的段落行號就是表決的行號。
     */
    public static function gazetteVotes(array $blocks)
    {
        $docs = [];
        foreach ($blocks as $b) {
            if (($b->區塊種類 ?? '') === '宣讀表決') {
                $docs[$b->文件編號] = true;
            }
        }
        if (!$docs) {
            return [];
        }
        $qs = LYAPI::qs(['公報文件代碼' => array_keys($docs), 'limit' => 200,
            'output_fields' => ['公報文件代碼', '行號', '表決型態', '表決時間', '表決議題', '表決結果', '贊成', '反對', '棄權']]);
        try {
            $res = LYAPI::apiQuery("/votes?{$qs}", '這場會議公報裡的記名表決');
        } catch (Exception $e) {
            return [];
        }
        $votes = [];
        foreach ($res->votes ?? [] as $v) {
            $votes[$v->公報文件代碼 . '|' . $v->行號] = $v;
        }
        return $votes;
    }

    /** 公報 PDF 連結（公報發言紀錄裡有的話） */
    public static function gazettePdfs($o)
    {
        $pdfs = [];
        foreach ($o->gazette_records as $r) {
            $url = $r->pdf_url ?? null;
            if (!$url) {
                continue;
            }
            $pdfs[$url] = [
                'url' => $url,
                'gazette_id' => $r->gazette_id ?? null,
                'agenda_id' => $r->agenda_id ?? null,
                'page_start' => $r->page_start ?? null,
                'page_end' => $r->page_end ?? null,
                'content' => $r->content ?? '',
                'meet_name' => $r->meet_name ?? '',
                'date' => ($r->meetingDate ?? [])[0] ?? '',
                'offset' => $r->pdf_page_offset ?? null,
                'docs' => $r->agenda_lcidc_ids ?? [],
            ];
        }
        return array_values($pdfs);
    }

    /**
     * 公報連結先開本站的公報閱讀器（一頁一頁的靜態頁面，不用先下載整份 PDF），使用者要原始檔再從閱讀器下載。
     * go.html 讀那冊的 index.json 把印刷頁碼換成 PDF 頁次；那冊還沒轉好時轉到 $official（立法院的 PDF）
     */
    public static function readerUrl($gazette_id, $page, $official = null)
    {
        if (!preg_match('#^\d{7,8}$#', (string)$gazette_id)) {
            return $official;
        }
        return 'https://lydata.ronny-s3.click/gazette-reader/go.html?' . http_build_query(array_filter([
            'g' => $gazette_id, 'p' => intval($page) ?: null, 'f' => $official,
        ]));
    }

    /**
     * 每則發言屬於公報哪個章節（各章節有自己的 PDF）。發言索引的「公報起始頁」是整份 doc 檔的起始頁，沒有逐則頁碼，
     * 所以改對章節：同一份 doc 檔（agenda_lcidc_ids）裡的章節依序排，發言的「段落」含章節名稱關鍵字就前進到那個章節，
     * 段落空白或對不到就沿用前一則（只往後、不往回）。
     * 回傳 [發言編號 => ['url', 'vol' 卷期冊, 'pages' 頁碼範圍文字, 'name' 章節名稱]]
     */
    public static function speechSources(array $pdfs, array $blocks)
    {
        $by_doc = [];
        foreach ($pdfs as $p) {
            foreach ($p['docs'] ?? [] as $d) {
                $by_doc[$d][] = $p;
            }
        }
        foreach ($by_doc as $d => $list) {
            usort($by_doc[$d], fn($x, $y) => [$x['gazette_id'], intval($x['page_start'])] <=> [$y['gazette_id'], intval($y['page_start'])]);
        }
        $names = [];
        foreach ($pdfs as $p) {
            $names[basename(parse_url($p['url'], PHP_URL_PATH))] = self::gazetteSectionName($p['content']);
        }
        $ret = [];
        $doc = null;
        $cur = 0;
        foreach ($blocks as $b) {
            // 匯入時已對到逐則頁次（PDF檔名＋PDF起始頁，印刷頁碼在公報起始頁／結束頁）；LYAPI 還沒加中文欄位名前是 pdf_file／pdf_page
            $file = $b->PDF檔名 ?? ($b->pdf_file ?? null);
            $pp = $b->PDF起始頁 ?? ($b->pdf_page ?? null);
            // 章節 PDF LCIDC01_{卷3碼}{期2～3碼}{冊2碼}_{序號}.pdf；較舊的公報沒有章節 PDF，是整冊 LCIDC01_{公報編號}.pdf
            if ($file and preg_match('#^LCIDC01_(\d{3})(\d{2,3})\d{2}(_\d+)?\.pdf$#', $file, $m)) {
                $ps = intval($b->公報起始頁 ?? 0);
                $pe = intval($b->公報結束頁 ?? 0);
                $ret[$b->發言編號] = [
                    'url' => self::readerUrl($b->公報編號 ?? null, $ps, sprintf('https://ppg.ly.gov.tw/ppg/PublicationBulletinDetail/download/communique1/final/pdf/%d/%02d/%s', $m[1], $m[2], $file) . ($pp ? '#page=' . intval($pp) : '')),
                    'vol' => self::gazetteVol((string)($b->公報編號 ?? '')),
                    'pages' => $ps ? ($ps . (($pe and $pe > $ps) ? '–' . $pe : '')) : '',
                    'name' => $names[$file] ?? '',
                    'exact' => true,
                ];
                continue;
            }
            $d = (string)($b->文件編號 ?? '');
            $list = $by_doc[$d] ?? [];
            if (!$list) {
                continue;
            }
            if ($d !== $doc) {
                $doc = $d;
                $cur = 0;
            }
            $sec = preg_replace('#\s+#u', '', (string)($b->段落 ?? ''));
            if ($sec !== '') {
                for ($j = $cur; $j < count($list); $j ++) {
                    $key = self::gazetteSectionKey($list[$j]['content']);
                    if ($key !== '' and mb_strpos($sec, $key) !== false) {
                        $cur = $j;
                        break;
                    }
                }
            }
            $p = $list[$cur];
            $ps = intval($p['page_start']);
            $pe = intval($p['page_end']);
            $ret[$b->發言編號] = [
                'url' => self::readerUrl($p['gazette_id'], $ps, $p['url']),
                'vol' => $p['gazette_id'] ? self::gazetteVol($p['gazette_id']) : '',
                'pages' => $ps ? ($ps . (($pe and $pe !== $ps) ? '–' . $pe : '')) : '',
                'name' => self::gazetteSectionName($p['content']),
            ];
        }
        return $ret;
    }

    /** 章節名稱拿來比對段落的關鍵字：法律／條例／預算案名稱，沒有就取前 8 字（報告事項、國是論壇、黨團提案…） */
    protected static function gazetteSectionKey($content)
    {
        $t = preg_replace('#\s+#u', '', preg_replace('#^討論事項#u', '', self::gazetteSectionName($content)));
        if (preg_match('#^(.{2,40}?(?:條例|預算案|法))#u', $t, $m)) {
            return $m[1];
        }
        return mb_substr($t, 0, 8);
    }

    /** 公報章節名稱：拿掉「（前接第一冊、後接第三冊）」這類分冊標記 */
    public static function gazetteSectionName($content)
    {
        $t = trim(preg_replace('#\s+#u', ' ', (string)$content));
        return trim(preg_replace('#[（(](?:前接|後接)[^）)]*[）)]#u', '', $t));
    }

    /** 公報卷期（公報編號 1156001 → 115卷60期1冊） */
    public static function gazetteVol($gazette_id)
    {
        $g = (string)$gazette_id;
        if (strlen($g) !== 7) {
            return $g;
        }
        return sprintf('%d卷%d期%d冊', intval(substr($g, 0, 3)), intval(substr($g, 3, 2)), intval(substr($g, 5, 2)));
    }

    /**
     * 這場討論的議案（含議案流程），給「同一案的下一步」用。
     * 議案編號取自會議資料的關係文書；再向 /bills 補議案流程與法律。
     */
    public static function billsOfMeet($meet)
    {
        $ids = [];
        foreach ($meet->bills as $b) {
            if (!empty($b->議案編號)) {
                $ids[] = $b->議案編號;
            }
        }
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_slice(array_unique($ids), 0, 100), 50) as $chunk) {
            $qs = LYAPI::qs(['議案編號' => $chunk, 'limit' => count($chunk), 'output_fields' => ['議案編號', '議案名稱', '議案流程', '法律編號', '議案狀態', '提案來源']]);
            $res = LYAPI::apiQuery("/bills?{$qs}", '這場討論的議案');
            foreach ($res->bills ?? [] as $b) {
                $out[$b->議案編號] = $b;
            }
        }
        $bills = [];
        foreach ($meet->bills as $b) {
            $bills[] = $out[$b->議案編號 ?? ''] ?? $b;
        }
        return $bills;
    }

    /** 跑馬燈：下一場、新上線 AI 轉錄稿、最近三讀；只放排程與已完成的結果 */
    public static function ticker()
    {
        $today = SiteHelper::today();
        $out = ['today' => $today, 'live' => 0, 'next' => null, 'ai' => null, 'third' => null];
        try {
            $qs = LYAPI::qs(['日期:' => SiteHelper::addDays($today, 1) . ',' . SiteHelper::addDays($today, 30), 'limit' => 10, 'sort' => '日期<', 'output_fields' => ['會議代碼', '會議種類', '日期', '會議標題', '會議資料', '資料狀態']]);
            $res = LYAPI::apiQuery("/meets?{$qs}", '跑馬燈：下一場');
            // 考察沒有會議頁，跳過；提早散會沒開的日子不算（剛散會的會議，後面排定的日子不是下一場）
            $next = null;
            foreach ((array)($res->meets ?? []) as $m) {
                if ($m->會議種類 === '考察') {
                    continue;
                }
                $not_held = (array)($m->資料狀態->未開會日期 ?? []);
                $future = array_values(array_filter((array)$m->日期, fn($d) => $d > $today and !in_array($d, $not_held, true)));
                if (!$future) {
                    continue;
                }
                if (!$next or min($future) < $next['date']) {
                    $md = ((array)($m->會議資料 ?? []))[0] ?? null;
                    $next = ['id' => $m->會議代碼, 'date' => min($future), 'label' => trim($md->會議單位 ?? '') ?: $m->會議種類];
                }
            }
            $out['next'] = $next;
        } catch (Exception $e) {
        }
        try {
            $qs = LYAPI::qs(['影片種類' => 'Full', '支援功能' => 'ai-transcript', 'limit' => 1, 'sort' => '日期>', 'output_fields' => ['IVOD_ID', '會議資料', '日期', '會議名稱']]);
            $res = LYAPI::apiQuery("/ivods?{$qs}", '跑馬燈：新上線 AI 轉錄稿');
            if (!empty($res->ivods[0])) {
                $v = $res->ivods[0];
                $out['ai'] = ['id' => $v->會議資料->會議代碼 ?? null, 'title' => $v->會議資料->{'會議代碼:str'} ?? ($v->會議名稱 ?? ''), 'date' => $v->日期];
            }
        } catch (Exception $e) {
        }
        try {
            $qs = LYAPI::qs(['會議種類' => '院會', '會議屬性' => '三讀', '日期:' => SiteHelper::addDays($today, -180) . ",{$today}", 'limit' => 1, 'sort' => '日期>', 'output_fields' => ['會議代碼', '日期', '三讀法案']]);
            $res = LYAPI::apiQuery("/meets?{$qs}", '跑馬燈：最近三讀');
            if (!empty($res->meets[0])) {
                $m = $res->meets[0];
                $out['third'] = ['id' => $m->會議代碼, 'date' => max((array)$m->日期), 'n' => count((array)($m->三讀法案 ?? []))];
            }
        } catch (Exception $e) {
        }
        return $out;
    }

    public static function fmtDate($d)
    {
        return SiteHelper::fmtFull($d);
    }

    public static function fmtDuration($seconds)
    {
        return SiteHelper::fmtSec($seconds);
    }

    /** "04:01:47" 或秒數 → 秒數 */
    public static function toSeconds($len)
    {
        if (is_numeric($len)) {
            return intval($len);
        }
        if (preg_match('#^(\d+):(\d+):(\d+)$#', (string)$len, $m)) {
            return $m[1] * 3600 + $m[2] * 60 + $m[3];
        }
        return 0;
    }

    /** 分享的那一段：[發言者, 內容]；那一秒不是段首（重新切分過）就取同一支影片、不晚於那一秒的最後一段 */
    public static function shareSpeech($anchor, array $gazette_blocks, array $ai_blocks)
    {
        if (!preg_match('#^ai-(\d+)-(\d+)#', $anchor, $am)) {
            return ['', ''];
        }
        $cands = [];
        foreach ($gazette_blocks as $b) {
            $cands[] = [$b->發言編號 ?? '', $b->發言者 ?? '', (string)($b->內文 ?? '')];
        }
        foreach ($ai_blocks as $b) {
            $cands[] = [$b['anchor'] ?? '', $b['name'] ?? '', implode('', array_map(fn($s) => $s['text'], $b['sentences'] ?? []))];
        }
        $best = null;
        foreach ($cands as $c) {
            if ($c[0] === $anchor) {
                $best = $c;
                break;
            }
            if (preg_match('#^ai-(\d+)-(\d+)#', $c[0], $cm) and $cm[1] === $am[1] and intval($cm[2]) <= intval($am[2])) {
                $best = $c;
            }
        }
        if (!$best) {
            return ['', ''];
        }
        return [trim($best[1]), trim(preg_replace('#\s+#u', ' ', strip_tags($best[2])))];
    }

    /**
     * 院會 AI 修正稿的主席是誰：院長、副院長輪流主持，AI 稿只寫「主席」。用影片原始聲音比對（pyannote 區段的
     * speaker_title 院長／副院長）對回每一段：該段影片時間到下一段之間，院長／副院長講最久的就是那段的主席；
     * 那段都沒比對到就沿用前一段。結果寫進 block 的「主席姓名」，回傳這天主持過的人（院長在前）。
     */
    public static function plenaryChairs(array $blocks)
    {
        $by_ivod = [];
        foreach ($blocks as $b) {
            $ivod = intval($b->影片->IVOD_ID ?? 0);
            if ($ivod) {
                $by_ivod[$ivod][] = $b;
            }
        }
        $chairs = [];
        foreach ($by_ivod as $ivod => $list) {
            try {
                $item = self::getIvod($ivod);
            } catch (Exception $e) {
                continue;
            }
            $segs = [];
            foreach ((array)($item->transcript->pyannote ?? []) as $p) {
                if (in_array($p->speaker_title ?? '', ['院長', '副院長'])
                    and preg_match('#^(\p{Han})(?:副院長|院長)(\p{Han}{1,3})$#u', (string)($p->speaker_name ?? ''), $m)) {
                    $segs[] = [floatval($p->start), floatval($p->end), $m[1] . $m[2], $p->speaker_title];
                }
            }
            if (!$segs) {
                continue;
            }
            usort($list, fn($a, $b) => floatval($a->影片->秒數 ?? 0) <=> floatval($b->影片->秒數 ?? 0));
            $prev = null;
            foreach ($list as $i => $b) {
                $from = floatval($b->影片->秒數 ?? 0);
                $to = isset($list[$i + 1]) ? floatval($list[$i + 1]->影片->秒數 ?? 0) : $from + 600;
                $to = max($to, $from + 5);
                $dur = [];
                foreach ($segs as [$s, $e, $name, $title]) {
                    $ov = min($e, $to) - max($s, $from);
                    if ($ov > 0) {
                        $dur[$name] = ($dur[$name] ?? 0) + $ov;
                    }
                }
                if ($dur) {
                    arsort($dur);
                    $prev = array_key_first($dur);
                }
                $isChair = (($b->發言者身分 ?? '') === '主席' or trim((string)($b->發言者 ?? '')) === '主席');
                if ($isChair and $prev) {
                    $b->主席姓名 = $prev;
                    $chairs[$prev] = $chairs[$prev] ?? null;
                }
            }
            foreach ($segs as [$s, $e, $name, $title]) {
                if (array_key_exists($name, $chairs)) {
                    $chairs[$name] = $title;
                }
            }
        }
        uksort($chairs, fn($a, $b) => [($chairs[$a] === '院長') ? 0 : 1, $a] <=> [($chairs[$b] === '院長') ? 0 : 1, $b]);
        return array_keys($chairs);
    }
}
