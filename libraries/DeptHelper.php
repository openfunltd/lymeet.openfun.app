<?php
/**
 * 部會：用 LYAPI meet 的「機關」欄位（匯入端依中央機關名稱清單從會議事由比對出來的）。
 * 先上一版：只算被找來開會（會議事由提到），被發言提到不算（2026-11-23 Claire）。
 */
class DeptHelper
{
    /** 各機關的會議場數（最近兩年），依場數排序：[['name', 'count']] */
    public static function counts()
    {
        $today = SiteHelper::today();
        $from = SiteHelper::addDays($today, -730);
        $qs = LYAPI::qs(['日期:' => "{$from},{$today}", 'limit' => 0, 'agg' => '機關', 'agg_size' => 200]);
        $res = LYAPI::apiQuery("/meets?{$qs}", '各機關的會議場數');
        $out = [];
        foreach ($res->aggs[0]->buckets ?? [] as $b) {
            $name = is_array($b->機關) ? ($b->機關[0] ?? '') : $b->機關;
            if ($name === '') {
                continue;
            }
            $out[] = ['name' => $name, 'count' => intval($b->count)];
        }
        usort($out, fn($a, $b) => $b['count'] <=> $a['count']);
        return $out;
    }

    /**
     * 中央機關的上下層關係：CCAPI（ly.cc.govapi.tw）立法院監督的機關，依人事行政總處機關代碼匯入，
     * 每筆有「分類」（院／二級機關／三級機關／國營事業）與「上層代碼」。機關代碼一年很少變，一天抓一次存在暫存目錄。
     * @return [代碼 => agency]，依「排序」
     */
    public static function ccAgencies()
    {
        $file = sys_get_temp_dir() . '/lymeet-cc-ly-agencies.json';
        if (file_exists($file) and filemtime($file) > time() - 86400) {
            return json_decode(file_get_contents($file), true) ?: [];
        }
        $url = 'https://ly.cc.govapi.tw/api/agencies?limit=1000&sort=' . urlencode('排序<');
        foreach (['代碼', '名稱', '分類', '上層代碼', '排序'] as $f) {
            $url .= '&output_fields=' . urlencode($f);
        }
        $curl = curl_init($url);
        $headers = ['Accept: application/json'];
        if (getenv('LYAPI_TOKEN')) {
            $headers[] = 'Authorization: Bearer ' . getenv('LYAPI_TOKEN');   // CCAPI 和 LYAPI 共用 token
        }
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'lymeet.openfun.app (' . ($_SERVER['HTTP_HOST'] ?? 'cli') . ')']);
        $start = microtime(true);
        $res = curl_exec($curl);
        $ok = curl_getinfo($curl, CURLINFO_HTTP_CODE) == 200;
        curl_close($curl);
        LYAPI::addLog($url, '中央機關的上下層關係（CCAPI）', sprintf('%.2fs', microtime(true) - $start));
        $json = $ok ? json_decode($res, true) : null;
        if (!$json or empty($json['agencies'])) {
            @touch($file, time() - 86400 + 600);   // 失敗的話 10 分鐘內不再試
            return file_exists($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
        }
        $out = [];
        foreach ($json['agencies'] as $a) {
            $out[$a['代碼']] = $a;
        }
        @file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
        return $out;
    }

    /** CCAPI 沒收的機關（籌備中、金控子公司、監察院附設）：直接指定上層機關名稱 */
    const PARENT_FALLBACK = ['國家人權委員會' => '監察院', '個人資料保護委員會' => '行政院', '臺灣銀行' => '財政部'];

    /**
     * /depts 分層：LYAPI 會議的「機關」只有名稱，先對到 CCAPI 的機關（名稱相同；或是「上層機關名稱＋這個名稱」，
     * 例：水利署→經濟部水利署，不會對到農業部農田水利署），上下層完全照 CCAPI 的「上層代碼」。
     * @return [['name' => 院名, 'count' => 場數或 null, 'items' => [['name', 'count', 'children' => [['name', 'count']]]]]]
     */
    public static function tree()
    {
        $cc = self::ccAgencies();
        $norm = fn($s) => str_replace(['台', '股份有限'], ['臺', ''], $s);
        $byName = [];
        foreach ($cc as $code => $a) {
            $byName[$norm($a['名稱'])] = $code;
        }
        $match = function ($name) use ($cc, $norm, $byName) {
            $n = $norm($name);
            if (isset($byName[$n])) {
                return $byName[$n];
            }
            foreach ($cc as $code => $a) {
                $p = $cc[$a['上層代碼'] ?? ''] ?? null;
                if ($p and $norm($a['名稱']) === $norm($p['名稱']) . $n) {
                    return $code;
                }
            }
            if (isset(self::PARENT_FALLBACK[$name]) and isset($byName[self::PARENT_FALLBACK[$name]])) {
                return 'parent:' . $byName[self::PARENT_FALLBACK[$name]];
            }
            return null;
        };
        // 每個有會議的機關掛到 CCAPI 的節點；往上找到「院」與院下面那一層（二級機關），三級機關、國營事業掛在二級機關底下
        $nodes = [];      // 代碼 => ['name', 'count', 'children' => []]
        $other = [];
        foreach (self::counts() as $d) {
            $code = $match($d['name']);
            if (is_null($code)) {
                $other[] = $d + ['children' => []];
                continue;
            }
            $chain = [];
            $c = str_starts_with($code, 'parent:') ? substr($code, 7) : $code;
            for ($i = 0; $c and isset($cc[$c]) and $i < 6; $i++) {
                array_unshift($chain, $c);
                $c = $cc[$c]['上層代碼'] ?? null;
            }
            $yuan = $chain[0];
            $nodes[$yuan] ??= ['name' => $cc[$yuan]['名稱'], 'count' => null, 'items' => []];
            if (str_starts_with($code, 'parent:')) {
                $chain[] = 'x:' . $d['name'];
            }
            if (count($chain) === 1) {
                $nodes[$yuan]['count'] = $d['count'];
                $nodes[$yuan]['name'] = $d['name'];
                continue;
            }
            $second = $chain[1];
            $nodes[$yuan]['items'][$second] ??= ['name' => $cc[$second]['名稱'] ?? substr($second, 2), 'count' => null, 'children' => []];
            if (count($chain) === 2) {
                $nodes[$yuan]['items'][$second]['count'] = $d['count'];
                $nodes[$yuan]['items'][$second]['name'] = $d['name'];      // 名稱用 LYAPI 的寫法，/dept/{名稱} 才找得到
            } else {
                // 子機關顯示 LYAPI 的簡稱（水利署），連結也用它
                $nodes[$yuan]['items'][$second]['children'][] = ['name' => $d['name'], 'count' => $d['count']];
            }
        }
        $total = fn($it) => ($it['count'] ?? 0) + array_sum(array_map(fn($c) => $c['count'], $it['children']));
        $out = [];
        foreach ($cc as $code => $a) {     // 院依 CCAPI 排序（總統府、國家安全會議、行政院、…）
            if (!isset($nodes[$code])) {
                continue;
            }
            $items = array_values($nodes[$code]['items']);
            usort($items, fn($x, $y) => $total($y) <=> $total($x));
            $nodes[$code]['items'] = $items;
            $out[] = $nodes[$code];
        }
        if ($other) {
            $out[] = ['name' => '其他', 'count' => null, 'items' => $other];
        }
        return $out;
    }

    /** 機關名稱清單（有會議的） */
    public static function names()
    {
        static $names = null;
        if (is_null($names)) {
            $names = array_map(fn($d) => $d['name'], self::counts());
        }
        return $names;
    }

    public static function isDept($name)
    {
        return in_array($name, self::names());
    }

    /** 事由提到這個機關的會議，新的在前 */
    public static function meets($name)
    {
        $qs = LYAPI::qs(['機關' => $name, 'limit' => 200, 'sort' => '日期>', 'output_fields' => MeetHelper::LIST_FIELDS]);
        $res = LYAPI::apiQuery("/meets?{$qs}", "事由提到{$name}的會議");
        $meets = [];
        foreach ($res->meets ?? [] as $m) {
            $o = MeetHelper::decorate($m);
            $o->topic = self::topic($o, $name);
            $meets[] = $o;
        }
        return $meets;
    }

    /** 題目取自事由中機關名稱後面的「」 */
    public static function topic($m, $name)
    {
        $c = $m->subject;
        $i = mb_strpos($c, $name);
        if ($i === false) {
            return null;
        }
        if (preg_match('#「([^」]{4,60})」#u', mb_substr($c, $i), $t)) {
            return $t[1];
        }
        return null;
    }

    /** 搜尋用：名稱符合的機關 */
    public static function search($q)
    {
        $out = [];
        foreach (self::names() as $name) {
            if (mb_strpos($name, $q) !== false or (mb_strlen($q) >= 3 and mb_strpos($q, $name) !== false)) {
                $out[] = $name;
            }
        }
        return $out;
    }
}
