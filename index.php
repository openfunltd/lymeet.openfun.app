<?php
include(__DIR__ . '/init.inc.php');

// 給 AI agent 與程式讀的說明：讀檔原樣輸出，不經 controller、不快取
$machine_docs = ['/skill.md' => 'skill.md', '/knowledge.md' => 'knowledge.md', '/llms.txt' => 'llms.txt'];
$machine_path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (isset($machine_docs[$machine_path])) {
    header('Content-Type: text/markdown; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/' . $machine_docs[$machine_path]);
    exit;
}

// Anubis 的 OG 抓取（UA Anubis-OGTag-Fetcher/）：在路由前只回精簡的 og meta，不渲染整頁
OgHelper::handle();

MiniEngine::dispatch(function($uri) {
    $path = urldecode(parse_url($uri, PHP_URL_PATH));
    if ($path == '/robots.txt') {
        return ['index', 'robots'];
    }
    if ($path == '/debug') {
        return ['index', 'debug'];
    }
    if ($path == '/meets') {
        return ['meet', 'index'];
    }
    if (preg_match('#^/meet/([^/]+)$#u', $path, $m)) {
        return ['meet', 'show', [$m[1]]];
    }
    if (preg_match('#^/meet/([^/]+)/(articles|budget)$#u', $path, $m)) {
        return ['meet', $m[2], [$m[1]]];
    }
    if (preg_match('#^/meet/([^/]+)/speech/([^/]+)$#u', $path, $m)) {
        return ['meet', 'speech', [$m[1], $m[2]]];
    }
    if ($path == '/legislators') {
        return ['legislator', 'index'];
    }
    if (preg_match('#^/legislator/([^/]+)$#u', $path, $m)) {
        return ['legislator', 'show', [$m[1]]];
    }
    if ($path == '/laws') {
        return ['law', 'index'];
    }
    if (preg_match('#^/law/([^/]+)/articles$#u', $path, $m)) {
        return ['law', 'articles', [$m[1]]];
    }
    if (preg_match('#^/law/([^/]+)$#u', $path, $m)) {
        return ['law', 'show', [$m[1]]];
    }
    // 分享短網址：/s/{IVOD_ID}/{影片秒數}（AI 轉錄稿的一段，對應錨點 #ai-{IVOD_ID}-{秒數}）
    if (preg_match('#^/s/(\d+)/(\d+(?:-\d+)?)$#', $path, $m)) {
        return ['meet', 'share', [$m[1], $m[2]]];
    }
    if ($path == '/depts') {
        return ['dept', 'index'];
    }
    if (preg_match('#^/dept/([^/]+)$#u', $path, $m)) {
        return ['dept', 'show', [$m[1]]];
    }
    if ($path == '/search') {
        return ['search', 'index'];
    }
    if ($path == '/learn') {
        return ['learn', 'index'];
    }
    if ($path == '/learn/ai') {
        return ['learn', 'ai'];
    }
    if ($path == '/learn/mcp') {
        return ['learn', 'mcp'];
    }
    if ($path == '/about') {
        return ['learn', 'about'];
    }
    if ($path == '/about-us') {
        return ['learn', 'team'];
    }
    return null;
});
