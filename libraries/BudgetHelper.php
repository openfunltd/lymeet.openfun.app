<?php
/**
 * 預算審查會議的預算科目（給 static/js/budget.js 的滑鼠提示用）。
 * 資料取自 openbudget 通用 API（https://budget.openfun.app/skill.md），lymeet 只負責從會議事由判斷年度與機關：
 *   /api/agencies/中央                    機關清單（名稱、主管機關、年度）
 *   /api/agency/中央/{機關id}?year=       科目（款項目節、本年度／上年度／前年度決算、用途別）與工作計劃
 *   /api/plan/中央/歲出/{編號}/{年度}     分支計畫；brief=1 只回名稱（比對用），完整的有預算數與說明（滑過時才抓）
 * 只處理總預算案的單位預算（含一般性補助款）；附屬單位預算（基金、國營事業）openbudget 沒有科目表，不標。
 * 審查會議看的是預算案，所以一律用 預算案（沒有才用 法定預算）。
 */
class BudgetHelper
{
    const API = 'https://budget.openfun.app/api';
    const WEB = 'https://budget.openfun.app';
    const TTL = 604800;   // 預算書一年才變一次，快取 7 天

    public static function fetch($path, $reason)
    {
        $url = self::API . $path;
        $file = sys_get_temp_dir() . '/lymeet-budget-' . md5($url) . '.json';
        if (file_exists($file) and filemtime($file) > time() - self::TTL and !is_null($j = json_decode(file_get_contents($file)))) {
            LYAPI::addLog($url, $reason, '快取');
            return $j;
        }
        $t = microtime(true);
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => getenv('OPENFUN_TOKEN') ? ['Authorization: Bearer ' . getenv('OPENFUN_TOKEN')] : []]);
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        LYAPI::addLog($url, $reason, round(microtime(true) - $t, 2));
        if ($code === 200 and !is_null($j = json_decode($body))) {
            @file_put_contents($file, $body);
            return $j;
        }
        if (file_exists($file) and !is_null($j = json_decode(file_get_contents($file)))) {
            return $j;
        }
        return null;
    }

    public static function norm($s)
    {
        return preg_replace('#[\s　]+#u', '', str_replace(['-', '─', '—', '－'], '－', (string)$s));
    }

    /** 這天的會議事由有沒有審總預算案（不打 API，頁面用來決定要不要載入 budget.js） */
    public static function isBudgetDay($meet, $day)
    {
        return (bool)preg_match('#\d{2,3}年度中央政府總預算#u', self::subject($meet, $day));
    }

    public static function subject($meet, $day)
    {
        return (string)(($meet->by_day[$day]['subject'] ?? null) ?: ($meet->subject ?? ''));
    }

    /**
     * 會議事由 → [年度, [[機關, 只看哪幾目或 null], …]]。
     * 事由一行一案：「繼續審查116年度中央政府總預算案關於交通部中央氣象署單位預算」
     * 「審查…總預算案有關財政部賦稅署、臺北國稅局、北區國稅局及所屬…歲出預算部分」
     * 「…直轄市及縣市政府一般性補助款-交通部主管第4目觀光署及所屬」
     * 附屬單位預算（基金、國營事業）、追加預算、特別預算的行跳過。
     */
    public static function targets($meet, $day)
    {
        $text = self::subject($meet, $day);
        if (!preg_match('#(\d{2,3})年度中央政府總預算#u', $text, $m)) {
            return [null, []];
        }
        $year = intval($m[1]);
        $list = self::fetch('/agencies/' . rawurlencode('中央'), '預算：機關清單');
        if (!$list) {
            return [$year, []];
        }
        // 每個機關的各種寫法，長的先比，比到就塗掉（「數位發展部數位產業署」不會再比到「數位發展部」）
        $forms = [];
        foreach ($list->機關 as $a) {
            if (!in_array($year, (array)$a->年度, true)) {
                continue;
            }
            $boss = preg_replace('#主管$#u', '', (string)$a->主管機關);
            foreach ([$a->名稱, $boss . $a->名稱] as $f) {
                foreach ([$f, preg_replace('#及所屬$#u', '', $f)] as $g) {
                    $g = self::norm($g);
                    if (mb_strlen($g) >= 3) {
                        $forms[$g] = $a;
                    }
                }
            }
        }
        uksort($forms, fn($x, $y) => mb_strlen($y) - mb_strlen($x));
        $out = [];
        foreach (preg_split('#\n#u', $text) as $line) {
            if (!preg_match('#總預算#u', $line) and !preg_match('#^[（(]?[一二三四五六七八九十]+[、）)]#u', $line)) {
                continue;
            }
            if (preg_match('#附屬單位預算|追加預算|特別預算|基金|股份有限公司|營業部分#u', $line) and !preg_match('#一般性補助款#u', $line)) {
                continue;
            }
            $l = self::norm($line);
            $only = null;
            if (preg_match('#一般性補助款－?(\S+?主管)第(\d+)目#u', $l, $mm)) {
                // 一般性補助款只審其中幾目（第4目觀光署及所屬）
                $l = str_replace($mm[0], '', $l);
                $only = [intval($mm[2])];
                foreach ($forms as $f => $a) {
                    if ($f === self::norm('一般性補助款－' . $mm[1])) {
                        $out[$a->機關id] = [$a, array_merge($out[$a->機關id][1] ?? [], $only)];
                    }
                }
                continue;
            }
            foreach ($forms as $f => $a) {
                if (($p = mb_strpos($l, $f)) !== false) {
                    $l = mb_substr($l, 0, $p) . str_repeat('＿', mb_strlen($f)) . mb_substr($l, $p + mb_strlen($f));
                    $out[$a->機關id] ??= [$a, null];
                }
            }
        }
        return [$year, array_values($out)];
    }

    /**
     * 這天會議審的各機關科目：給前端比對與顯示。
     * 回傳 ['year' => 116, 'agencies' => [[id, name, aliases, boss, url, mu => [[n, name, code, now, last, final, jie => […]]], use => [[name, amount]], plans => [[name, code, mu, jie]]], …]]
     */
    public static function vocab($meet, $day)
    {
        [$year, $targets] = self::targets($meet, $day);
        $out = ['year' => $year, 'agencies' => []];
        foreach ($targets as [$a, $only]) {
            $d = self::fetch('/agency/' . rawurlencode('中央') . '/' . rawurlencode($a->機關id) . '?year=' . $year, "預算：{$a->名稱}");
            $k = $d->科目->預算案 ?? ($d->科目->法定預算 ?? null);
            if (!$k) {
                continue;
            }
            $kind = isset($d->科目->預算案) ? '預算案' : '法定預算';
            $boss = preg_replace('#主管$#u', '', (string)$a->主管機關);
            $aliases = array_values(array_unique(array_filter([$a->名稱, preg_replace('#及所屬$#u', '', $a->名稱), $boss . $a->名稱, $boss . preg_replace('#及所屬$#u', '', $a->名稱)],
                fn($x) => mb_strlen($x) >= 3 and !str_starts_with($x, $boss . $boss))));
            $code2pos = [];
            $mu = [];
            foreach ($k->目 ?? [] as $x) {
                if ($only and !in_array(intval($x->目), $only, true)) {
                    continue;
                }
                $jie = [];
                $code2pos[$x->編號] = [intval($x->目), null];
                foreach ($x->節 ?? [] as $y) {
                    $jie[] = ['n' => intval($y->節), 'name' => $y->名稱, 'code' => $y->編號, 'now' => $y->本年度 ?? null, 'last' => $y->上年度 ?? null, 'final' => $y->前年度決算 ?? null];
                    $code2pos[$y->編號] = [intval($x->目), intval($y->節)];
                }
                $mu[] = ['n' => intval($x->目), 'name' => $x->名稱, 'code' => $x->編號, 'now' => $x->本年度 ?? null, 'last' => $x->上年度 ?? null, 'final' => $x->前年度決算 ?? null, 'jie' => $jie];
            }
            // 用途別：2 個字的（保險、運費）太容易撞到一般用語，不列
            $use = [];
            foreach ($k->用途別 ?? [] as $u) {
                if (mb_strlen($u->名稱) >= 3) {
                    $use[] = ['name' => $u->名稱, 'amount' => $u->金額 ?? null, 'level' => $u->層級 ?? null];
                }
            }
            // 分支計畫名稱（brief：只有名稱，比對用；預算數與說明滑過時才抓）
            $plans = [];
            foreach ($d->工作計劃 ?? [] as $w) {
                if (empty($w->分支明細) or !isset($code2pos[$w->編號])) {
                    continue;
                }
                $p = self::fetch('/plan/' . rawurlencode('中央') . '/' . rawurlencode('歲出') . '/' . rawurlencode($w->編號) . '/' . $year . '?brief=1&kind=' . rawurlencode($kind), "預算：{$a->名稱} {$w->工作計劃} 分支計畫");
                foreach ($p->records ?? [] as $r) {
                    foreach ($r->明細 ?? [] as $x) {
                        if (intval($x->層級 ?? -1) === 0 and mb_strlen($x->用途別名稱) >= 4) {
                            $plans[] = ['name' => $x->用途別名稱, 'code' => $w->編號, 'mu' => $code2pos[$w->編號][0], 'jie' => $code2pos[$w->編號][1]];
                        }
                    }
                }
            }
            $out['agencies'][] = [
                'id' => $a->機關id, 'name' => $a->名稱, 'aliases' => $aliases, 'kuan' => $k->款名 ?? null, 'xiang' => $k->項名 ?? null,
                'kind' => $kind, 'total' => $k->合計 ?? null, 'url' => self::WEB . '/agency/show/' . rawurlencode('中央') . '/' . rawurlencode($a->機關id) . '/' . $year,
                'mu' => $mu, 'use' => $use, 'plans' => $plans,
            ];
        }
        return $out;
    }

    /** 分支計畫的預算數、上年度、說明（滑過時才抓；完整的 plan 回應較大） */
    public static function plan($code, $year, $name)
    {
        $p = self::fetch('/plan/' . rawurlencode('中央') . '/' . rawurlencode('歲出') . '/' . rawurlencode($code) . '/' . intval($year) . '?kind=' . rawurlencode('預算案'), "預算：分支計畫 {$name}");
        foreach ($p->records ?? [] as $r) {
            foreach ($r->明細 ?? [] as $x) {
                if (intval($x->層級 ?? -1) === 0 and $x->用途別名稱 === $name) {
                    $last = null;
                    foreach ($x->歷年資料 ?? [] as $h) {
                        if (intval($h->年度) === intval($year) - 1) {
                            $last = $h->預算數 ?? null;
                        }
                    }
                    $desc = preg_replace('#\s+#u', '', (string)($x->說明 ?? ''));
                    return ['name' => $name, 'now' => $x->預算數 ?? null, 'last' => $last, 'unit' => $x->承辦單位 ?? null,
                        'desc' => mb_strlen($desc) > 300 ? mb_substr($desc, 0, 300) . '…' : $desc,
                        'url' => self::WEB . '/budget/plan/' . rawurlencode('中央') . '/' . rawurlencode('歲出') . '/' . rawurlencode($code) . '/' . intval($year) . '?kind=' . rawurlencode('預算案')];
                }
            }
        }
        return null;
    }
}
