<?php

class LearnController extends MiniEngine_Controller
{
    /** /learn 立法院怎麼運作 */
    public function indexAction()
    {
        $this->view->nav = 'learn';
        $this->view->title = '立法院怎麼運作';
        $this->view->description = '法案三讀通過、總統公布後，才成為法律。';
    }

    /** /learn/mcp 使用 AI MCP */
    public function mcpAction()
    {
        $this->view->nav = 'learn';
        $this->view->title = '使用 AI MCP';
        $this->view->description = '把歐噴資料庫 MCP 接進 Claude、ChatGPT、Gemini，用 AI 查本站的會議、發言與逐字稿。';
    }

    /** /about 關於資料 */
    public function aboutAction()
    {
        $this->view->nav = 'learn';
        $this->view->title = '關於資料';
        $this->view->cover_from = '2012/02';
        $this->view->description = '本站逐字稿的來源、版本與標示。';
    }

    /** /about-us 關於我們 */
    public function teamAction()
    {
        $this->view->nav = '';
        $this->view->title = '關於我們';
    }
}
