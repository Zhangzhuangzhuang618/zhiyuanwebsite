<?php
// No credentials or production services are loaded. Use synthetic in-memory data.
require dirname(__DIR__).'/vendor/autoload.php';
use app\model\Database;
use app\model\CmsArticle;
use app\model\CmsCases;
use app\service\Editorial;
use app\service\EditorContent;

define('PUBLIC_PATH',dirname(__DIR__).'/public/');
define('UPLOAD_PATH',PUBLIC_PATH.'upload/');
date_default_timezone_set('Asia/Shanghai');
Database::init(['type'=>'sqlite','database'=>':memory:','prefix'=>'zw_']);
$db=Database::getInstance();
require __DIR__.'/EditorFixture.php';
$migration=file_get_contents(dirname(__DIR__).'/database/migrations/006_editor.sql');
$db->exec($migration);
$db->exec($migration);
$phase2 = require dirname(__DIR__).'/database/migrations/007_editor_tools.php';
$phase2($db);
$phase2($db);
$db->exec(file_get_contents(dirname(__DIR__).'/database/migrations/008_workflow.sql'));
function check($condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function denied(callable $fn, string $error): void {
    try {$fn();} catch (Throwable $e) {
        if ($e instanceof $error) return;
        throw $e;
    }
    throw new RuntimeException("Expected $error");
}
foreach (['article','case'] as $kind) {
    $service=new Editorial($kind,':memory:');
    $model=$kind==='case'?new CmsCases():new CmsArticle();
    $table=$model->getTable();
    $fields=EditorContent::fields(['title'=>'测试草稿','nav_id'=>$kind==='case'?9:11,'content'=>'<p>测试 &amp; 图文</p>']);
    $save=fn($id,$rev,$data)=>$service->change($id,$rev,'save',$data,'测试');
    $tableHtml='<table><thead><tr><th scope="col">路线</th></tr></thead><tbody><tr><th scope="row">天河到番禺</th></tr></tbody></table>';
    $rich=$tableHtml.'<h2 id="quote-omissions">项目情况</h2><p style="text-indent: 2em; mso-line-height-rule: exactly; text-align: left;">'
        .'<strong>正文</strong><a href="https://example.com/notice">公示</a></p>'
        .'<p style="background:url(https://example.com/bg);color:var(--ink)"><img src="/static/home/images/icon_line.jpg" alt="现场"></p>';
    $draft=$save(0,0,array_merge($fields,['title'=>'格式测试'.$kind,'content'=>$rich]));
    $preview=$service->preview($draft['id'],1)['content'];
    check($service->item($draft['id'])['fields']['content']===$rich,'preview preserves original draft');
    check(strpos($preview,$tableHtml)!==false,'keep row and column headers in preview');
    check(strpos($preview,'<h2 id="quote-omissions">项目情况</h2>')!==false && strpos($preview,'<strong>正文</strong><a href="https://example.com/notice">公示</a>')!==false,'preserve heading, bold and link');
    check(strpos($preview,'text-indent: 2em')!==false && strpos($preview,'text-align: left')!==false && strpos($preview,'mso-')===false,'filter individual styles');
    check(strpos($preview,'<p><img src="/static/home/images/icon_line.jpg" alt="现场"></p>')!==false,'drop unsupported styles without losing image');
    $service->change($draft['id'],1,'publish',['privacy'=>'1'],'测试');
    check($model->find($draft['id'])['content']===$preview,'published content matches preview');
    foreach (['<p scope="col">正文</p>','<table><tr><th scope="invalid">表头</th></tr></table>',
              '<p style="mso-foo:1" onclick="bad()">正文</p>','<p style="mso-foo:1"><a href="javascript:bad()">链接</a></p>'] as $bad) {
        $unsafe=$save(0,0,array_merge($fields,['content'=>$bad]));
        denied(fn()=>$service->preview($unsafe['id'],1),InvalidArgumentException::class);
        denied(fn()=>$service->change($unsafe['id'],1,'publish',['privacy'=>'1'],'测试'),InvalidArgumentException::class);
    }
    $current=$save(0,0,$fields);
    $id=$current['id'];
    $change=fn($rev,$action,$input=[])=>$service->change($id,$rev,$action,$input,'测试');
    check(!$model->find($id) && !$model->findWhere(['id'=>$id]) && !$model->select(['id'=>$id]),'hidden draft');
    check(!$model->paginate(['id'=>$id])['total'],'hidden count');
    check((int)$service->listing(['id'=>$id,'stage'=>'draft'])['total']===1,'draft searchable once');
    denied(fn()=>$change(1,'publish'),InvalidArgumentException::class);
    $v=$change(1,'publish',['privacy'=>'1']);
    check($v['state']==='live' && $v['push'] && $v['revision']===2,'first publication');
    $public=$model->find($id);
    $version=$service->history($id)[0]['id'];
    denied(fn()=>$change(1,'publish',['privacy'=>'1']),DomainException::class);
    $next=$save($id,2,array_merge($fields,['title'=>'修改稿','sketch'=>'隐藏摘要']));
    check($next['state']==='changed' && $public===$model->find($id),'draft cannot change public record');
    denied(fn()=>$save($id,2,$fields),DomainException::class);
    check($service->preview($id,3)['title']==='修改稿' && $public===$model->find($id),'preview without public changes');
    denied(fn()=>$service->preview($id,2),DomainException::class);
    $db->exec("CREATE TRIGGER fail_write BEFORE INSERT ON zw_editor_history BEGIN SELECT raise(ABORT,'write failure'); END;");
    denied(fn()=>$change(3,'publish',['privacy'=>'1']),PDOException::class);
    check($model->find($id)===$public && $service->item($id)['revision']===3,'rollback public fields, history and work');
    $db->exec('DROP TRIGGER fail_write');
    $change(3,'publish',['privacy'=>'1']);
    $save($id,4,array_merge($fields,['title'=>'需要备份的修改']));
    $old=$change(5,'recover',['confirm'=>1,'version'=>$version]);
    check($old['fields']['title']==='测试草稿' && $model->find($id)['title']==='修改稿','recover only changes draft');
    $backup=$service->history($id)[0];
    check($service->history($id,$backup['id'])['title']==='需要备份的修改','recover backs up draft');
    $change(6,'offline',['confirm'=>1]);
    check(!$model->find($id) && !$model->select(['id'=>$id]),'offline');
    $change(7,'trash',['confirm'=>1]);
    check($service->item($id)['state']==='trash' && !$model->find($id),'trash');
    $change(8,'restore',['confirm'=>1]);
    check(!$model->find($id),'restore does not publish');
    $rev=9;
    foreach ([['title'=>''],['content'=>'<p><br>&nbsp;</p>'],['pending'=>1],['nav_id'=>998],['image'=>'/upload/missing.png'],['content'=>'<h1>标题</h1>']] as $data) {
        $save($id,$rev++,array_merge($fields,$data));
        denied(fn()=>$change($rev,'publish',['privacy'=>'1']),InvalidArgumentException::class);
    }
    $save($id,$rev++,array_merge($fields,['content'=>'<img src="/static/home/images/icon_line.jpg">']));
    if ($kind==='case') check($change($rev,'publish',['privacy'=>'1'])['state']==='live','image-only case');
    else denied(fn()=>$change($rev,'publish',['privacy'=>'1']),InvalidArgumentException::class);
}
$news=new Editorial('article',':memory:');
check($news->listing([])['total']>100 && count($news->listing(['page'=>6])['rows'])>0,'all pages');
check($news->listing(['nav_id'=>'11','id'=>'3'])['total']===1,'ID + category');
check($news->listing(['to'=>'2000-01-01','id'=>3])['total']===0,'date cutoff');
$db->exec("UPDATE zw_cms_article SET target='merged_article',status=0,link='/detail/news3.html' WHERE id=2");
check((new CmsArticle())->mergedTarget(2)==='/detail/news3.html','preserve redirect');
denied(fn()=>$news->change(3,0,'offline',['confirm'=>1],'admin'),InvalidArgumentException::class);
$geo=new \app\service\GeoNewsPublisher($db,['site_url'=>'https://www.zhiyuanbj.cn','target_nav_id'=>11]);
$payload=['schema_version'=>'zhiyuan-news-payload@1','platform_code'=>'official_site',
    'title'=>'广州企业搬迁如何规划人员车辆与物品交接流程','body_html'=>'<p>模拟接口新增一篇测试新闻，保留发布回执。</p>',
    'summary'=>'从需求确认、现场勘察到物品交接，说明企业搬迁的关键步骤。',
    'seo_keywords'=>['广州搬迁'],'meta_description'=>'广州企业搬迁流程说明，涵盖需求确认、现场勘察和物品交接。'];
$request=['payload'=>$payload,'payload_hash'=>hash('sha256',$geo::canonicalJson($payload)),
    'content_version_id'=>'12345678-1234-4321-8080-123456789abc'];
$response=$geo->publish($request,'editor-geo-test')['response'];
$article=(int)$response['external_id'];
$draft=$news->item($article)['fields'];
$draft['content']='<p>人工调整新闻正文</p>';
$news->change($article,0,'save',$draft,'test');
$news->change($article,1,'publish',['privacy'=>'1'],'test');
check($news->history($article)[1]['actor']==='GEO Content OS','initial version provenance');
check($geo->publish($request,'editor-geo-test')['response']===$response,'replay after manual revision');
check($geo->status((string)$article)===$response,'immutable GEO receipt');
check((new CmsArticle())->find($article)['content']===$draft['content'],'GEO replay does not overwrite edits');
$brandCheck = static fn($text) => \app\service\PublicationReview::review('article',0,EditorContent::fields(['content'=>$text]))['notes'];
check(!$brandCheck('志远搬家 https://www.zhiyuanbj.cn 020-85627757 18924177677'),'allow Zhiyuan brand and contacts');
check(count($brandCheck('zrbanjia.com 400-837-2383'))===2,'flag mismatched site and hotline');
$fragment='这是一段供隔离测试使用的长句用来验证旧文可以按正文内容查到对应的原文入口';
$db->prepare("UPDATE zw_cms_article SET title=?,content=? WHERE id=3")->execute(['同题检查',"<p>$fragment</p>"]);
foreach ([['title'=>'同题检查'],['content'=>"<p>$fragment</p>"]] as $example) {
    $notes=\app\service\PublicationReview::review('case',0,EditorContent::fields($example))['notes'];
    check(in_array('/detail/news3.html',array_column($notes,'url'),true),'duplicate article link');
}
$test=$news->change(0,0,'save',EditorContent::fields(['title'=>'同题检查','nav_id'=>11,'content'=>'<p>日式搬家350元</p>']),'test');
denied(fn()=>$news->change($test['id'],1,'publish',['privacy'=>'1'],'test'),InvalidArgumentException::class);
$news->change($test['id'],1,'publish',['privacy'=>'1','reason'=>'历史报价'],'test');
check($news->history($test['id'])[0]['reason']==='历史报价','private review note');
echo "PASS: migrations, draft isolation, rollback, conflict, privacy, restore, history, legacy IDs, redirects, filters, image-only rules\n";
