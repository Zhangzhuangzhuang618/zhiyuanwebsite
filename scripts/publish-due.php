<?php
// CLI only. The host scheduler is opt-in; never run this against the demo router.
if (PHP_SAPI!=='cli') exit(1);
define('ROOT_PATH',dirname(__DIR__).'/');
define('PUBLIC_PATH',ROOT_PATH.'public/');
define('UPLOAD_PATH',PUBLIC_PATH.'upload/');
define('RUNTIME_PATH',ROOT_PATH.'runtime/');
require ROOT_PATH.'vendor/autoload.php';
$config=require ROOT_PATH.'app/config/site.php';
if (empty($config['workflow']['schedule']) || !empty($config['app']['editor_test'])) {
    fwrite(STDERR,"Scheduling disabled.\n");exit(1);
}
date_default_timezone_set('Asia/Shanghai');
\app\model\Database::init($config['database']);
$queue=new \app\service\Publishing($config,$config['admin']['username']);
$completed=$queue->runDue();
if ($completed) {
    foreach (glob(RUNTIME_PATH.'cache/*.php')?:[] as $file) {
        if (strpos(basename($file),'config_')!==0) @unlink($file);
    }
}
foreach ($completed as $task) {
    if (!$task['push']) continue;
    $path=($task['kind']==='article'?'/detail/news':'/detail_cases').$task['doc_id'].'.html';
    $push=new \app\service\BaiduUrlPush($config['baidu_push']??[]);
    $push->submit(rtrim($config['app']['site_url'],'/').$path);
}
echo count($completed)." published. Check task status in the admin console.\n";
