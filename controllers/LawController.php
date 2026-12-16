<?php

class LawController extends MiniEngine_Controller
{
    /** /laws：本站有會議討論過的法律，依議案數排序 */
    public function indexAction()
    {
        $this->view->laws = LawHelper::listLaws();
        $this->view->nav = 'laws';
        $this->view->title = '法律';
    }

    /** /law/{法律編號} */
    public function showAction($code)
    {
        try {
            $law = LawHelper::get($code);
        } catch (LYAPI_NotFound $e) {
            $this->view->what = '法律';
            $this->view->title = '找不到這個法律';
            http_response_code(404);
            $this->view->nav = 'laws';
            echo $this->view->partial('error/notfound', $this->view);
            return $this->noview();
        }
        $name = $law->名稱;
        $this->view->law = $law;
        $this->view->name = $name;
        $this->view->code = $code;
        $meets = [];
        $this->view->processes = LawHelper::processes($code, $meets);
        $this->view->process_meets = $meets;
        $this->view->nav = 'laws';
        $this->view->title = $name;
        $this->view->description = "{$name} 的修法進度：審查會議、黨團協商、三讀會議";
    }

    /**
     * /law/{法律編號}/articles?b=議案編號,…&date=YYYY-MM-DD&k=條號鍵,…[&passed=三讀日期]（JSON）
     * 法律頁修法進度卡片上的條號：date 當天的現行條文，以及卡片上各提案怎麼改這一條（給 static/js/articles.js）
     */
    public function articlesAction($code)
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!preg_match('#^\d{5}$#', $code)) {
            http_response_code(404);
            echo '{}';
            return $this->noview();
        }
        try {
            $law = LawHelper::get($code);
        } catch (LYAPI_NotFound $e) {
            http_response_code(404);
            echo '{}';
            return $this->noview();
        }
        $date = preg_match('#^\d{4}-\d{2}-\d{2}$#', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
        $bills = array_values(array_filter(array_slice(explode(',', (string)($_GET['b'] ?? '')), 0, 100), fn($b) => preg_match('#^\d{6,20}$#', $b)));
        $keys = array_values(array_filter(array_slice(explode(',', (string)($_GET['k'] ?? '')), 0, 200), fn($k) => preg_match('#^\d{1,4}(?:-\d{1,3})?$#', $k)));
        $passed = preg_match('#^\d{4}-\d{2}-\d{2}$#', $_GET['passed'] ?? '') ? $_GET['passed'] : null;
        header('Cache-Control: public, max-age=3600');
        echo json_encode(['date' => $date, 'laws' => $keys ? ArticleHelper::lookupBills($code, $law->名稱, $bills, $date, $keys, $passed) : []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $this->noview();
    }
}
