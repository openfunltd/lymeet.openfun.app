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
}
