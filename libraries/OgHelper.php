<?php
/**
 * Anubis 的 OG passthrough：沒通過驗證的訪客（多半是爬蟲、LINE／Facebook 預覽）來時，
 * Anubis 會用 UA「Anubis-OGTag-Fetcher/」先抓一次頁面，只為了取 <meta og:*>。
 * 會議頁完整渲染要打很多次 LYAPI，這裡在路由前攔下來，只回精簡 HTML（title、description、og:*，body 留空），
 * 每種頁面最多打一到三次 LYAPI；搜尋、AJAX、其他頁不給 OG，直接 404。做法同 lawtrace 的 OgHelper。
 */
class OgHelper
{
    const UA_PREFIX = 'Anubis-OGTag-Fetcher/';
    const SITE = 'LyMeet 立法院會議逐字稿';
    const HOME_DESC = '不用等公報，用 AI 轉錄稿對照影片看會議。';

    public static function isOgFetcher()
    {
        return strpos($_SERVER['HTTP_USER_AGENT'] ?? '', self::UA_PREFIX) === 0;
    }

    /** 攔到就直接輸出並結束；不是 OG 抓取就什麼都不做 */
    public static function handle()
    {
        if (!self::isOgFetcher()) {
            return;
        }
        $path = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $path = rtrim($path, '/') ?: '/';
        $static = [
            '/' => [self::SITE, self::HOME_DESC],
            '/meets' => ['會議', '立法院院會、委員會、公聽會的會議列表與逐字稿。'],
            '/legislators' => ['立委', '立法委員在立法院會議的發言紀錄。'],
            '/laws' => ['法律', '法律的修法進度：審查會議、黨團協商、三讀會議。'],
            '/depts' => ['部會', '各部會被邀請列席的立法院會議。'],
            '/learn' => ['立法院怎麼運作', '法案三讀通過、總統公布後，才成為法律。'],
            '/learn/ai' => ['AI 轉錄流程', '本站的 AI 轉錄稿、AI 修正稿怎麼產生：只用 AI 還原會議裡說過的話，不產生摘要或評論。'],
            '/learn/mcp' => ['使用 AI MCP', '把歐噴資料庫 MCP 接進 Claude、ChatGPT、Gemini，用 AI 查本站的會議、發言與逐字稿。'],
            '/about' => ['關於資料', '本站逐字稿的來源、版本與標示。'],
            '/about-us' => ['關於我們', self::HOME_DESC],
        ];
        try {
            if (isset($static[$path])) {
                self::output($static[$path][0], $static[$path][1]);
            }
            // 分享短網址：這一段的發言者與內容
            if (preg_match('#^/s/(\d+)/(\d+(?:-\d+)?)$#', $path, $m)) {
                self::share($m[1], $m[2]);
            }
            if (preg_match('#^/meet/([^/]+)$#u', $path, $m)) {
                $meet = MeetHelper::getMeet($m[1]);
                self::output($meet->title, mb_substr($meet->subject ?: $meet->title, 0, 150));
            }
            if (preg_match('#^/legislator/([^/]+)$#u', $path, $m)) {
                self::output($m[1], "{$m[1]} 在立法院會議的發言紀錄");
            }
            if (preg_match('#^/law/([^/]+)$#u', $path, $m)) {
                $name = LawHelper::get($m[1])->名稱;
                self::output($name, "{$name} 的修法進度：審查會議、黨團協商、三讀會議");
            }
            if (preg_match('#^/dept/([^/]+)$#u', $path, $m) and DeptHelper::isDept($m[1])) {
                self::output($m[1], "邀請{$m[1]}列席的立法院會議");
            }
        } catch (Exception $e) {
            // LYAPI 讀不到就不重試，當找不到
        }
        self::notFound();
    }

    /** /s/{IVOD_ID}/{秒數}：影片 1 次 + AI 版本清單 1 次 + AI 修正稿 1 次（沒有修正稿就用影片裡的 AI 轉錄稿） */
    protected static function share($ivod_id, $sec)
    {
        $ivod = MeetHelper::getIvod(intval($ivod_id));
        $meet_id = $ivod->會議資料->會議代碼 ?? null;
        if (!$meet_id) {
            self::notFound();
        }
        $meet_title = $ivod->會議資料->{'會議代碼:str'} ?? $ivod->會議名稱 ?? $meet_id;
        $day = $ivod->日期 ?? null;
        $anchor = 'ai-' . intval($ivod_id) . "-{$sec}";
        $gz_blocks = [];
        $ai_blocks = [];
        $shown = MeetHelper::displayAiVersions(MeetHelper::aiVersions($meet_id));
        if (isset($shown['AI修正'])) {
            $av = MeetHelper::aiVersion($meet_id, $shown['AI修正']->版本, $day);
            $gz_blocks = $av['blocks'] ?? [];
        }
        if (!$gz_blocks) {
            $ai_blocks = TranscriptHelper::build($ivod, [])['blocks'] ?? [];
        }
        [$who, $text] = MeetHelper::shareSpeech($anchor, $gz_blocks, $ai_blocks);
        $title = ($who !== '' ? "{$who}｜" : '') . "{$meet_title}（" . SiteHelper::rocYmd($day) . '）';
        $desc = $text !== ''
            ? '「' . mb_substr($text, 0, 100) . (mb_strlen($text) > 100 ? '……' : '') . '」（AI 轉錄稿，可能有錯字或認錯人，請以影片核對）'
            : self::HOME_DESC;
        self::output($title, $desc, false);
    }

    protected static function output($title, $description, $suffix = true)
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $full = ($suffix and $title !== self::SITE) ? "{$title}｜" . self::SITE : $title;
        $origin = SiteHelper::origin();
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=86400');
        header('X-OG-Mode: 1');
        echo '<!DOCTYPE html><html lang="zh-Hant-TW"><head><meta charset="UTF-8">'
            . '<title>' . $e($full) . '</title>'
            . '<meta name="description" content="' . $e($description) . '">'
            . '<meta property="og:type" content="website">'
            . '<meta property="og:site_name" content="' . $e(self::SITE) . '">'
            . '<meta property="og:locale" content="zh_TW">'
            . '<meta property="og:url" content="' . $e($origin . strtok($_SERVER['REQUEST_URI'] ?? '/', '#')) . '">'
            . '<meta property="og:title" content="' . $e($full) . '">'
            . '<meta property="og:description" content="' . $e($description) . '">'
            . '<meta property="og:image" content="' . $e($origin) . '/static/img/og.png">'
            . '<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">'
            . '<meta name="twitter:card" content="summary_large_image">'
            . '</head><body></body></html>';
        exit;
    }

    protected static function notFound()
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=86400');
        header('X-OG-Mode: 1');
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>404</title></head><body></body></html>';
        exit;
    }
}
