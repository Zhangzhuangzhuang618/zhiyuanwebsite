<?php
require dirname(__DIR__).'/vendor/autoload.php';
use app\model\Database;
use app\model\CmsArticle;
use app\service\Publishing;
use app\service\Editorial;
use app\service\EditorContent;

define('PUBLIC_PATH',dirname(__DIR__).'/public/');
date_default_timezone_set('Asia/Shanghai');
$config=['admin'=>['username'=>'root'],'database'=>['type'=>'sqlite','database'=>':memory:','prefix'=>'zw_'],
    'workflow'=>array_fill_keys(['team','batch','merge','blocks','schedule'],true)];
Database::init($config['database']);
$db=Database::getInstance();
require __DIR__.'/EditorFixture.php';
$dir=dirname(__DIR__).'/database/migrations/';
$db->exec(file_get_contents($dir.'006_editor.sql'));
(require $dir.'007_editor_tools.php')($db);
for ($i=0;$i<2;$i++) $db->exec(file_get_contents($dir.'008_workflow.sql'));
function ok($b,$msg){if(!$b)throw new RuntimeException($msg);}
function reject(callable $cb){
    try{$cb();}catch(LogicException $e){return;}
    throw new RuntimeException('expected rejection');
}
$root=new Publishing($config,'root');
foreach (['editor','publisher'] as $role) $root->account(['username'=>$role,'password'=>bin2hex(random_bytes(12)),'role'=>$role]);
$ed=new Publishing($config,'editor');$pub=new Publishing($config,'publisher');
$service=new Editorial('article',':memory:');
$fields=EditorContent::fields(['title'=>'流程样稿甲','nav_id'=>11,'content'=>'<p>隔离演练</p>']);
$draft=$ed->change('article',0,0,'save',$fields);
$id=$draft['id'];$approval=['confirm'=>1,'privacy'=>'1','reason'=>'模拟稿'];
reject(fn()=>$ed->change('article',$id,1,'publish',$approval));
reject(fn()=>$ed->batch('article',[$id=>1],'publish',$approval));
reject(fn()=>$pub->change('article',$id,1,'publish',$approval));
$ed->review('article',$id,1,'submit',[]);
$pub->review('article',$id,1,'return',['note'=>'请补齐']);
ok($ed->overview()['flows'][0]['note']==='请补齐','review note');
$due=$approval+['due'=>date('Y-m-d\TH:i',time()+300)];
for($i=1;$i<=2;$i++){
    $ed->review('article',$id,$i,'submit',[]);
    $pub->review('article',$id,$i,'approve',[]);
    $pub->review('article',$id,$i,'schedule',$due);
    ok(!$service->item($id)['live'],'rehearsal rolled back');
    if($i===1){
        $fields['title']='流程样稿乙';
        $ed->change('article',$id,1,'save',$fields);
        ok($root->overview()['tasks'][0]['state']==='paused','edit cancels');
        reject(fn()=>$pub->change('article',$id,2,'publish',$approval));
    }
}
$db->exec("UPDATE zw_editor_schedule SET due=1");
ok(count($root->runDue())===1 && !$pub->runDue(),'run only once');
ok($service->item($id)['state']==='live','scheduled publication');

function article($title,$text){
    global $root,$approval;
    $d=$root->change('article',0,0,'save',EditorContent::fields(['title'=>$title,'content'=>$text,'nav_id'=>11]));
    $root->change('article',$d['id'],1,'publish',$approval);
    return $d['id'];
}
$left=article('原文甲','<p>部分内容甲</p>');
$right=article('原文乙','<p>部分内容乙</p>');
$other=article('交叉链接',"<a href=\"/detail/news$left.html\">链接</a>");
$rows=[$left=>2,$right=>2,$id=>3];
$check=$root->merge($rows,$id,'');
$m=$root->merge($rows,$id,$check['hash']);
$model=new CmsArticle();
foreach([$left,$right] as $source)ok($model->mergedTarget($source)==="/detail/news$id.html",'redirect');
ok(strpos($model->find($other)['content'],"news$id.html")!==false,'replacement');
reject(fn()=>$root->merge([$left=>3,$id=>3],$left,''));
$root->undo($m['run']);
ok($model->find($left) && !$model->mergedTarget($left),'merge restored');
$r=$root->batch('article',[$left=>$service->item($left)['revision'],$right=>-1],'offline',$approval);
ok(!$model->find($left)&&$model->find($right),'mixed batch');
$root->undo($r['run']);
ok($model->find($left),'batch restored');
$b=['category'=>'套餐','name'=>'演练','body'=>'测试价甲'];
$root->block($b+$root->block($b));
$block=$root->overview()['blocks'][0];
$dynamic=article('动态',Publishing::markup($block,true));
$fixed=article('历史',Publishing::markup($block,false));
$block['body']='测试价乙';
$plan=$root->block($block);
ok(count($plan['affected'])===1,'preview');
$root->block($block+['hash'=>$plan['hash']]);
ok(strpos($model->find($dynamic)['content'],'测试价乙')!==false,'live');
ok(strpos($model->find($fixed)['content'],'测试价甲')!==false,'frozen');

$revision=$service->item($fixed)['revision'];
$run=$root->batch('article',[$fixed=>$revision],'category',$approval+['nav'=>12]);
ok((int)$model->find($fixed)['nav_id']===12,'batch category');
$edited=$service->item($fixed);
$root->change('article',$fixed,$edited['revision'],'save',array_merge($edited['fields'],['title'=>'更新后再编辑']));
reject(fn()=>$root->undo($run['run']));
ok($service->item($fixed)['fields']['title']==='更新后再编辑','undo conflict preserves draft');
$fields['title']='任务失败后重试';
$doc=$ed->change('article',0,0,'save',$fields);
$x=$doc['id'];
$ed->review('article',$x,1,'submit',[]);
$pub->review('article',$x,1,'approve',[]);
$pub->review('article',$x,1,'schedule',$due);
$ed->change('article',$x,1,'save',$fields);
ok($root->overview()['tasks'][0]['state']==='waiting','no-op save preserves approval');
$pub->review('article',$x,1,'revoke',[]);
ok($root->overview()['tasks'][0]['state']==='paused','revocation pauses schedule');
$root->review('article',$x,1,'schedule',$due);
$db->exec("UPDATE zw_editor_schedule SET due=1;CREATE TRIGGER fail_task BEFORE UPDATE ON zw_cms_article BEGIN SELECT RAISE(ABORT,'test');END;");
$root->runDue();
ok($root->overview()['tasks'][0]['state']==='failed' && $service->item($x)['state']==='draft','failure rolls back');
$db->exec('DROP TRIGGER fail_task');
$root->review('article',$x,1,'schedule',$due);
$db->exec("UPDATE zw_editor_schedule SET due=1");
ok(count($root->runDue())===1,'rescheduled');
echo "PASS: accounts, review, schedules, batch recovery, redirects, component impact\n";
