<?php
// Isolated browser-test server. Never loads production config or business data.
$directory = getenv('CASE_EDITOR_TEST_DIR');
if (!$directory || !is_dir($directory)) { http_response_code(500); exit('Missing test directory'); }
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(403); exit;
}
session_save_path($directory);
$root = dirname(__DIR__);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/(static|upload)/[a-zA-Z0-9_./-]+\\.(?:css|js|woff2?|ttf|svg|jpeg|jpg|webp|png|gif|ico)$~iD', $path)
    && strpos($path, '..') === false) {
    if (is_file($root . '/public' . $path)) return false;
    http_response_code(404); exit;
}
require $root . '/vendor/autoload.php';
define('VIEW_PATH',$root . '/app/view/');
define('PUBLIC_PATH',$root . '/public/');
define('ROOT_PATH',$root . '/');
define('__CITY__','');
date_default_timezone_set('Asia/Shanghai');
define('UPLOAD_PATH',$directory.'/upload/');
define('RUNTIME_PATH', $directory . '/');
define('__LANG__', 'zh-cn');
$config = ['app' => ['admin_path' => 'test-admin','editor_test'=>true], 'database' => ['type' => 'sqlite', 'database' => $directory . '/test.sqlite', 'prefix' => 'zw_'], 'admin' => ['username' => 'test', 'password_hash' => password_hash('test-password', PASSWORD_BCRYPT, ['cost'=>4])], 'upload' => ['max_size' => 1048576]];
$config['workflow']=array_fill_keys(['team','blocks','batch','merge','schedule'],true);
if (!file_exists($directory . '/test.sqlite')) {
    $db = new PDO('sqlite:'.$directory.'/test.sqlite');
    require __DIR__.'/EditorFixture.php';
    $db->exec(file_get_contents($root.'/database/migrations/006_editor.sql'));
    (require $root.'/database/migrations/007_editor_tools.php')($db);
    $db->exec(file_get_contents($root.'/database/migrations/008_workflow.sql'));
    $db->exec("UPDATE zw_cms_cases SET title='旧案例', image='', nav_id=9, content='<p>原始正文 &amp; 特殊字符</p><p><img src=\"/static/home/images/icon_line.jpg\" /></p>',status=1,delete_time=NULL WHERE id=1");
    $db->exec("UPDATE zw_cms_article SET title='旧新闻',image='',content='<p>测试原文</p>',nav_id=11,status=1,delete_time=NULL WHERE id=1");
    $db->exec("UPDATE zw_cms_article SET status=0,target='merged_article',link='/detail/news3.html' WHERE id=2");
    $db->prepare("UPDATE zw_cms_article SET title='路线报价',image='',content=?,nav_id=11,status=1,delete_time=NULL WHERE id=4")
        ->execute(["<p>测试路线</p>\r\n".'<table><thead><tr><th scope="col">路线</th></tr></thead><tbody><tr><th scope="row">天河到番禺</th></tr></tbody></table>']);
}
\app\model\Database::init($config['database']);
(new \app\core\App($config))->run();
