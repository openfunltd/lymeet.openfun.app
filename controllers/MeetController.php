<?php

class MeetController extends MiniEngine_Controller
{
    /** 整場發言數不超過這個就一次顯示所有公報文件 */
    const SINGLE_PAGE_LIMIT = 3000;
    /** 附件、議事錄超過這個字數，頁面只放摘要，展開時才抓全文 */
    const LAZY_CHARS = 5000;

    /** /meets：今天、最近 3 天、已排定（未來 7 天）、更早的會議；篩選列在前端做 */
    public function indexAction()
    {
        $today = SiteHelper::today();
        $before = preg_match('#^\d{4}-\d{2}-\d{2}$#', $_GET['before'] ?? '') ? $_GET['before'] : null;
        $term = intval($_GET['term'] ?? 0);
        $this->view->term = in_array($term, LegislatorHelper::TERMS) ? $term : null;
        $this->view->session = null;
        if ($this->view->term) {
            // 依屆、會期列會議：沒指定會期（或會期不存在）就用這一屆最後一個會期
            $sessions = MeetHelper::termSessions($term);
            $session = intval($_GET['session'] ?? 0);
            if (!in_array($session, $sessions)) {
                $session = $sessions ? end($sessions) : 1;
            }
            $meets = MeetHelper::listSession($term, $session);
            $dates = array_merge([], ...array_map(fn($m) => $m->dates, $meets));
            $days = $dates ? MeetHelper::groupByDay($meets, min($dates), max($dates)) : [];
            krsort($days);
            $this->view->sessions = $sessions;
            $this->view->session = $session;
            $this->view->session_days = $days;
            $this->view->all_meets = $meets;
            $this->view->older_only = false;
            $this->view->nav = 'meets';
            $this->view->title = "第 {$term} 屆第 {$session} 會期的會議";
            return;
        }
        if ($before) {
            // 更早的會議：翻頁，一次 30 天
            $to = $before;
            $from = SiteHelper::addDays($to, -29);
            $meets = MeetHelper::listMeets($from, $to);
            $days = MeetHelper::groupByDay($meets, $from, $to);
            krsort($days);
            $this->view->older_only = true;
            $this->view->older_days = $days;
            $this->view->older_from = $from;
            $this->view->older_to = $to;
            $this->view->prev_before = SiteHelper::addDays($from, -1);
            $this->view->nav = 'meets';
            $this->view->title = '更早的會議';
            return;
        }
        $from = SiteHelper::addDays($today, -30);
        $to = SiteHelper::addDays($today, 7);
        $meets = MeetHelper::listMeets($from, $to);
        $days = MeetHelper::groupByDay($meets, $from, $to);
        $this->view->today = $today;
        $this->view->today_meets = $days[$today] ?? [];
        $past = array_filter($days, fn($d) => $d < $today, ARRAY_FILTER_USE_KEY);
        krsort($past);
        $recent_days = array_slice($past, 0, 3, true);
        $this->view->recent_days = $recent_days;
        $this->view->older_days = array_slice($past, 3, null, true);
        $next = array_filter($days, fn($d) => $d > $today, ARRAY_FILTER_USE_KEY);
        ksort($next);
        $this->view->next_days = $next;
        $this->view->older_only = false;
        $this->view->prev_before = SiteHelper::addDays($from, -1);
        $this->view->all_meets = $meets;
        $this->view->nav = 'meets';
        $this->view->title = '會議';
    }

    /**
     * 分享短網址 /s/{IVOD_ID}/{影片秒數}：用 LYAPI 查影片屬於哪場會議、哪一天，直接顯示那場會議頁（AI 轉錄稿、那一天），
     * 前端再補上 #ai-{IVOD_ID}-{秒數} 捲到那一段；預覽卡片（og）放這一段的發言者和內容。不需要短網址對照表。
     */
    public function shareAction($ivod_id, $sec)
    {
        $ivod_id = intval($ivod_id);
        try {
            $ivod = MeetHelper::getIvod($ivod_id);
        } catch (LYAPI_NotFound $e) {
            $ivod = null;
        }
        $meet_id = $ivod->會議資料->會議代碼 ?? null;
        if (!$meet_id) {
            $this->view->what = '段落';
            $this->view->title = '找不到這個段落';
            http_response_code(404);
            return $this->renderNotFound();
        }
        $_GET['from'] = 'ai';
        $_GET['date'] = $ivod->日期 ?? '';
        $_GET['ivod'] = $ivod_id;
        $ret = $this->showAction($meet_id);
        if (!isset($this->view->meet) or http_response_code() === 404) {
            return $ret;
        }
        $anchor = "ai-{$ivod_id}-{$sec}";
        $this->view->share_anchor = $anchor;
        $this->view->share_url = SiteHelper::origin() . "/s/{$ivod_id}/{$sec}";
        [$who, $text] = MeetHelper::shareSpeech($anchor, (array)($this->view->gazette['blocks'] ?? []), (array)($this->view->ai['blocks'] ?? []));
        $m = $this->view->meet;
        $when = SiteHelper::rocYmd($ivod->日期 ?? $m->date);
        if ($text !== '') {
            $this->view->og_title = ($who !== '' ? "{$who}｜" : '') . "{$m->title}（{$when}）";
            $gz = ($this->view->view_mode === 'gazette' && !$this->view->ai_version);
            $this->view->og_description = '「' . mb_substr($text, 0, 100) . (mb_strlen($text) > 100 ? '……' : '') . '」'
                . ($gz ? '' : '（AI 轉錄稿，可能有錯字或認錯人，請以影片核對）');
        }
        return $this->draw('meet/show');
    }

    /** /meet/{會議代碼}?doc=&view=&from=ai */
    public function showAction($id)
    {
        try {
            $meet = MeetHelper::getMeet($id);
        } catch (LYAPI_NotFound $e) {
            $this->view->what = '會議';
            $this->view->title = '找不到這個會議';
            http_response_code(404);
            return $this->renderNotFound();
        }
        // 考察在外地，沒有影片、也沒有公報紀錄，不做會議頁
        if ($meet->type === '考察') {
            $this->view->title = '考察沒有會議頁';
            $this->view->nav = 'meets';
            http_response_code(404);
            $this->view->meet = $meet;
            echo $this->view->partial('error/inspection', $this->view);
            return $this->noview();
        }
        [$fulls, $clips] = MeetHelper::getIvods($id);
        // 發言索引有這場會議就算公報定稿（黨團協商的紀錄不經公報目錄，meet 沒有 公報發言紀錄 欄位）
        $docs = MeetHelper::gazetteDocs($id);
        if ($docs and $meet->status !== 'gazette') {
            [$meet->status, $meet->status_label] = ['gazette', MeetHelper::STATUS_LABEL['gazette']];
        }
        // 跨好幾天的會議一次只看一天（?date=，預設第一天）：議程、時間、與會人員、逐字稿、影片都只放那天的
        $day = null;
        $day_docs = [];
        if (count($meet->dates) > 1) {
            foreach ($meet->dates as $d) {
                $day_docs[$d] = $docs ? MeetHelper::gazetteDocs($id, $d) : [];
            }
            $day = $_GET['date'] ?? '';
            if (!in_array($day, $meet->dates, true)) {
                // 舊連結只帶 ?doc=：跳到那份文件的那天
                $day = $meet->dates[0];
                foreach ($day_docs as $d => $dd) {
                    if (isset($dd[$_GET['doc'] ?? ''])) {
                        $day = $d;
                        break;
                    }
                }
            }
            $docs = $day_docs[$day];
            $on_day = fn($v) => substr($v->開始時間 ?? '', 0, 10) === $day;
            $fulls = array_values(array_filter($fulls, $on_day));
            $clips = array_values(array_filter($clips, $on_day));
        }
        $sections = MeetHelper::meetSections($id);
        MeetHelper::attachSectionsByIds([$meet]);
        $meet->segmented = count($sections) > 0;
        $meet->segmenter = $sections ? ($sections[0]->切分器 ?? null) : null;
        $meet->kinds = MeetHelper::kindsOf($meet);

        $view = $_GET['view'] ?? null;
        if (!in_array($view, ['gazette', 'ai'])) {
            $view = $docs ? 'gazette' : 'ai';
        }

        // AI 逐字稿的各處理版本（?ver=原始-1、規則層-1…，開發中比較用）：轉成公報發言的形狀，走公報版的畫法
        $ai_versions = MeetHelper::aiVersions($id);
        $ai_version = null;
        $gazette = null;
        // 版本：公報出來就只看公報版；沒有公報、有 AI修正 就用 AI修正。/debug 開啟後才能用 ?ver=／?view= 切換
        $debug = SiteHelper::isDebug();
        $ver = $debug ? ($_GET['ver'] ?? '') : '';
        if (!$debug and $docs) {
            $view = 'gazette';
        }
        $shown = MeetHelper::displayAiVersions($ai_versions);
        if ($ver === '' and !$docs and isset($shown['AI修正']) and !($debug and isset($_GET['view']))) {
            $ver = $shown['AI修正']->版本;
        }
        if ($ver !== '' and isset($ai_versions[$ver])) {
            $av = MeetHelper::aiVersion($id, $ver, $day);
            if ($av and $av['blocks']) {
                $ai_version = $av['meta'];
                $view = 'gazette';
                $loaded = array_keys($av['docs']);
                $times = MeetHelper::speechTimes($av['blocks']);
                $units = MeetHelper::sectionUnits($av['sections'], $id, $loaded, $times);
                $gazette = [
                    'doc_id' => $loaded[0],
                    'docs' => $av['docs'],
                    'single' => true,
                    'jump_doc' => null,
                    'blocks' => $av['blocks'],
                    'times' => $times,
                    'votes' => [],
                    'units' => $units,
                    'starts' => MeetHelper::sectionStarts($units, $loaded),
                    'segmented' => count($av['sections']) > 0,
                    'pages' => [],
                    'doc_pages' => [],
                ];
            }
        }
        $ai_chairs = [];
        if ($ai_version) {
            // 院會的 AI 稿只寫「主席」：用聲音比對補上每段是院長還是副院長主持
            if ($meet->type === '院會') {
                $ai_chairs = MeetHelper::plenaryChairs($gazette['blocks']);
            }
        } elseif ($view === 'gazette') {
            if ($docs) {
                $doc_id = $_GET['doc'] ?? '';
                if (!isset($docs[$doc_id])) {
                    $doc_id = array_key_first($docs);
                }
                // 整場不超過門檻就一次顯示所有文件（?doc= 變成捲到那份）；超過的（還沒重匯清掉誤切附件的舊資料）照舊一次一份
                $single = array_sum($docs) <= self::SINGLE_PAGE_LIMIT;
                $blocks = $single ? MeetHelper::gazetteMeetSpeeches($id, $day) : MeetHelper::gazetteSpeeches($id, $doc_id);
                $loaded = $single ? array_keys($docs) : [$doc_id];
                $times = MeetHelper::speechTimes($blocks);
                if ($day) {
                    $sections = array_values(array_filter($sections, fn($s) => isset($docs[$s->文件編號 ?? ''])));
                }
                $units = $sections ? MeetHelper::sectionUnits($sections, $id, $loaded, $times) : MeetHelper::legacyUnits($blocks, $times);
                if ($single and $sections) {
                    // 整場一次顯示時，文件照段落目錄的單元順序排（目錄照開會順序；文件編號是公報刊登順序，
                    // 院會-11-6-6 的國是論壇登在後一冊，會排到討論事項後面）。目錄裡沒有的文件照文件編號接在後面
                    $rank = [];
                    foreach ($units as $u) {
                        foreach ($u['items'] as $it) {
                            if ($it['doc'] and !isset($rank[$it['doc']])) {
                                $rank[$it['doc']] = count($rank);
                            }
                        }
                    }
                    $doc_order = array_flip(array_keys($docs));
                    $key = fn($b) => [$rank[$b->文件編號] ?? PHP_INT_MAX, $doc_order[$b->文件編號] ?? PHP_INT_MAX, intval($b->順序)];
                    usort($blocks, fn($a, $b) => $key($a) <=> $key($b));
                    uksort($docs, fn($a, $b) => [$rank[$a] ?? PHP_INT_MAX, $doc_order[$a]] <=> [$rank[$b] ?? PHP_INT_MAX, $doc_order[$b]]);
                    $loaded = array_keys($docs);
                }
                $by_doc = [];
                foreach ($blocks as $b) {
                    $by_doc[$b->文件編號][] = $b;
                }
                $gazette = [
                    'doc_id' => $doc_id,
                    'docs' => $docs,
                    'single' => $single,
                    'jump_doc' => ($single and isset($_GET['doc'])) ? $doc_id : null,
                    'blocks' => $blocks,
                    'times' => $times,
                    'votes' => MeetHelper::gazetteVotes($blocks),
                    'units' => $units,
                    'starts' => MeetHelper::sectionStarts($units, $loaded),
                    'segmented' => count($sections) > 0,
                    'pages' => self::docPages($by_doc[$doc_id] ?? $blocks),
                    'doc_pages' => array_map([self::class, 'docPages'], $by_doc),
                ];
            } else {
                // 公報發言紀錄有了但索引還沒匯入（cron 每 3 小時）：退回 AI 轉錄稿
                $view = 'ai';
            }
        }

        $ai = null;
        $ai_ivod = null;
        $ai_fulls = array_values(array_filter($fulls, fn($f) => in_array('ai-transcript', (array)($f->支援功能 ?? []))));
        if ($view === 'ai' and $ai_fulls) {
            $want = intval($_GET['ivod'] ?? 0);
            foreach ($ai_fulls as $f) {
                if (!$ai_ivod or intval($f->IVOD_ID) === $want) {
                    $ai_ivod = $f;
                }
            }
            // 少數影片標了 ai-transcript 但逐字稿是空的，換下一支
            $candidates = array_merge([$ai_ivod], array_filter($ai_fulls, fn($f) => $f !== $ai_ivod));
            foreach ($candidates as $f) {
                $item = MeetHelper::getIvod($f->IVOD_ID);
                $built = TranscriptHelper::build($item, $clips);
                if ($built['sentences'] > 0) {
                    $ai_ivod = $f;
                    $ai = $built;
                    break;
                }
            }
        }

        $this->view->meet = $meet;
        $this->view->day = $day;
        // 每份文件是哪一天（舊的 #發言編號 連結對不到時，前端用這個跳到那天）
        $doc_day = [];
        foreach ($day_docs as $d => $dd) {
            foreach (array_keys($dd) as $doc) {
                $doc_day[$doc] = $d;
            }
        }
        $this->view->doc_day = $doc_day;
        $this->view->fulls = $fulls;
        $this->view->clips = $clips;
        $this->view->ai_fulls = $ai_fulls;
        $this->view->view_mode = $view;
        $this->view->gazette = $gazette;
        $this->view->ai = $ai;
        $this->view->ai_ivod = $ai_ivod;
        $this->view->ai_slides = $ai_ivod ? MeetHelper::ivodSlides($ai_ivod->IVOD_ID) : [];
        $this->view->ai_versions = $ai_versions;
        $this->view->ai_version = $ai_version;
        $this->view->ai_chairs = $ai_chairs;
        $this->view->has_docs = (bool)$docs;
        $this->view->debug = $debug;
        $this->view->pdfs = $ai_version ? [] : MeetHelper::gazettePdfs($meet);   // AI 版本不是公報，不列公報 PDF
        $this->view->bills = ($gazette or $ai or $meet->status !== 'novideo') ? MeetHelper::billsOfMeet($meet) : [];
        $this->view->from_ai = ($_GET['from'] ?? '') === 'ai';
        $this->view->nav = 'meets';
        $this->view->title = $meet->title;
        $this->view->description = mb_substr($meet->subject ?: $meet->title, 0, 150);
    }

    /** /meet/{會議代碼}/speech/{發言編號}[?skip=N]：長附件、長宣讀內容展開時抓全文（HTML 片段） */
    public function speechAction($id, $speech_id)
    {
        $b = MeetHelper::gazetteSpeech($speech_id);
        if (!$b or strpos($speech_id, '-') === false) {
            http_response_code(404);
            return $this->noview();
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        // ?skip=N：只要第 N 個字之後（宣讀收合區塊裡「請宣讀…」那行之後的內容）
        $text = (string)($b->內文 ?? '');
        $skip = max(0, intval($_GET['skip'] ?? 0));
        echo nl2br(htmlspecialchars(trim($skip ? mb_substr($text, $skip) : $text), ENT_QUOTES));
        return $this->noview();
    }

    /**
     * 發言提到的法條：?date=會議日期&k=法律編號:條號鍵,…（前端 static/js/articles.js 從發言找出來的）
     * 回 JSON：會議當天的現行條文、這場會議議案裡各提案的修正版本（ArticleHelper::lookup）
     */
    public function articlesAction($id)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $m = MeetHelper::getMeet($id);
        } catch (Exception $e) {
            http_response_code(404);
            echo '{}';
            return $this->noview();
        }
        $date = preg_match('#^\d{4}-\d{2}-\d{2}$#', $_GET['date'] ?? '') ? $_GET['date'] : ($m->date ?? date('Y-m-d'));
        $wanted = [];
        foreach (array_slice(explode(',', (string)($_GET['k'] ?? '')), 0, 200) as $k) {
            if (preg_match('#^(\d{5}):(\d{1,4}(?:-\d{1,3})?)$#', $k, $mm)) {
                $wanted[$mm[1]][] = $mm[2];
            }
        }
        header('Cache-Control: public, max-age=3600');
        if (!empty($_GET['keys'])) {
            echo json_encode(['date' => $date, 'keys' => ArticleHelper::keysByLaw($m, $date)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return $this->noview();
        }
        echo json_encode(['date' => $date, 'laws' => $wanted ? ArticleHelper::lookup($m, $date, $wanted) : []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $this->noview();
    }

    /**
     * 預算審查會議的預算科目（前端 static/js/budget.js）：?date=會議日期 → 這天審的機關科目（BudgetHelper::vocab）；
     * 加 plan=工作計畫編號&year=年度&name=分支計畫名稱 → 那個分支計畫的預算數與說明
     */
    public function budgetAction($id)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $m = MeetHelper::getMeet($id);
        } catch (Exception $e) {
            http_response_code(404);
            echo '{}';
            return $this->noview();
        }
        header('Cache-Control: public, max-age=3600');
        if (preg_match('#^\d{10}$#', $_GET['plan'] ?? '')) {
            echo json_encode(BudgetHelper::plan($_GET['plan'], intval($_GET['year'] ?? 0), (string)($_GET['name'] ?? '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return $this->noview();
        }
        $date = preg_match('#^\d{4}-\d{2}-\d{2}$#', $_GET['date'] ?? '') ? $_GET['date'] : ($m->date ?? date('Y-m-d'));
        echo json_encode(BudgetHelper::vocab($m, $date), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $this->noview();
    }

    /** 這份文件的公報頁碼範圍（取自發言的公報起始頁／結束頁） */
    public static function docPages(array $blocks)
    {
        $min = null;
        $max = null;
        $gazette_id = null;
        foreach ($blocks as $b) {
            $gazette_id = $gazette_id ?: ($b->公報編號 ?? null);
            if (!empty($b->公報起始頁)) {
                $min = is_null($min) ? intval($b->公報起始頁) : min($min, intval($b->公報起始頁));
            }
            if (!empty($b->公報結束頁)) {
                $max = is_null($max) ? intval($b->公報結束頁) : max($max, intval($b->公報結束頁));
            }
        }
        return ['from' => $min, 'to' => $max, 'gazette_id' => $gazette_id];
    }

    protected function renderNotFound()
    {
        $this->view->nav = 'meets';
        echo $this->view->partial('error/notfound', $this->view);
        return $this->noview();
    }
}
