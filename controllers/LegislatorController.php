<?php

class LegislatorController extends MiniEngine_Controller
{
    /** /legislators?term=11&by=area|committee&session=N：先選屆別，再依選區或委員會分組 */
    public function indexAction()
    {
        $term = intval($_GET['term'] ?? 0);
        if (!in_array($term, LegislatorHelper::TERMS)) {
            $term = MeetHelper::defaultTerm();
        }
        $by = ($_GET['by'] ?? '') === 'committee' ? 'committee' : 'area';
        $this->view->term = $term;
        $this->view->by = $by;
        $session = null;
        if ($by === 'committee') {
            $sessions = LegislatorHelper::sessions($term);
            $session = intval($_GET['session'] ?? 0);
            if (!in_array($session, $sessions)) {
                $session = end($sessions) ?: null;
            }
            $this->view->sessions = $sessions;
        }
        $this->view->session = $session;
        $this->view->groups = LegislatorHelper::grouped($term, $by, $session);
        $this->view->parties = LegislatorHelper::parties($term);
        $this->view->nav = 'people';
        $this->view->title = '立委';
    }

    /** /legislator/{姓名}?q=&days=&role=chair&before=YYYY-MM-DD（翻頁：這天以前的會議） */
    public function showAction($name)
    {
        try {
            $info = LegislatorHelper::get($name);
        } catch (LYAPI_NotFound $e) {
            $this->view->what = '人';
            $this->view->title = '找不到這個人';
            http_response_code(404);
            $this->view->nav = 'people';
            echo $this->view->partial('error/notfound', $this->view);
            return $this->noview();
        }
        $q = trim((string)($_GET['q'] ?? ''));
        $days = intval($_GET['days'] ?? 0);
        $before = preg_match('#^\d{4}-\d{2}-\d{2}$#', $_GET['before'] ?? '') ? $_GET['before'] : null;
        $from = in_array($days, [3, 7, 30, 90]) ? SiteHelper::addDays(SiteHelper::today(), -$days) : null;
        $chair = ($_GET['role'] ?? '') === 'chair';
        $result = LegislatorHelper::speeches($name, $q, $before, $from, null, $chair ? '主席' : '委員');
        $this->view->chair = $chair;
        $this->view->chair_count = LegislatorHelper::chairCount($name);
        [$meet_count, $speech_count] = LegislatorHelper::meetCount($name);
        $rounds = LegislatorHelper::rounds($name);
        $this->view->info = $info;
        $this->view->name = $name;
        $this->view->q = $q;
        $this->view->days = $days;
        $this->view->result = $result;
        $this->view->rounds = $rounds;
        $this->view->meet_count = $meet_count;
        $this->view->speech_count = $speech_count;
        $this->view->nav = 'people';
        $this->view->title = $name;
        $this->view->description = "{$name} 在立法院會議的發言紀錄";
    }
}
