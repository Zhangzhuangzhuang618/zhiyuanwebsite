<?php
namespace app\service;

use app\model\Database;
use InvalidArgumentException as Problem;

final class Publishing
{
    private $db;
    private $config;
    private $actor;
    private $role;

    public function __construct(array $config, string $actor)
    {
        $this->db=Database::getInstance();
        $this->config=$config;
        $this->actor=$actor;
        $this->role=self::role($config,$actor);
    }

    public static function role(array $config,string $actor,?int $generation=null): string
    {
        if ($actor==='') return '';
        if ($actor===($config['admin']['username']??null)) return 'admin';
        if (empty($config['workflow']['team'])) return '';
        $q=Database::getInstance()->prepare('SELECT role,generation FROM zw_editor_users WHERE username=?');
        $q->execute([$actor]);
        $user=$q->fetch();
        if (!$user || ($generation!==null && (int)$user['generation']!==$generation)) return '';
        return in_array($user['role'],['editor','publisher'],true)?$user['role']:'';
    }

    public function enabled(string $feature): bool
    {
        return !empty($this->config['workflow'][$feature]);
    }

    private function q(string $sql,array $args=[]): \PDOStatement
    {
        $q=$this->db->prepare($sql);
        $q->execute($args);
        return $q;
    }

    private function editor(string $kind): Editorial
    {
        return new Editorial($kind,$this->config['database']['database']);
    }

    private function requireAccess(string $feature, array $roles): void
    {
        if (!$this->enabled($feature) || !in_array($this->role,$roles,true)) throw new Problem('无权执行或功能未启用。',403);
    }

    public function log(string $action,string $subject,string $result='成功'): void
    {
        $this->q('INSERT INTO zw_editor_audit(actor,action,subject,result,created) VALUES(?,?,?,?,?)',
            [$this->actor,$action,$subject,mb_substr($result,0,300),time()]);
    }

    private function atomic(callable $fn)
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $result=$fn();
            $this->db->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    public function account(array $data): array
    {
        $this->requireAccess('team',['admin']);
        $name=trim($data['username']??'');
        $role=$data['role']??'';
        if (!preg_match('/^[\pL\d_.-]{2,36}$/uD',$name) || $name===$this->actor ||
            !in_array($role,['publisher','editor','disabled'],true)) throw new Problem('账号名或角色无效，配置管理员不可修改。');
        $old=$this->q('SELECT * FROM zw_editor_users WHERE username=?',[$name])->fetch();
        $password=$data['password']??'';
        if ((!$old || $password!=='') && (strlen($password)<12 || strlen($password)>72)) throw new Problem('新密码需要 12–72 字节。');
        $hash=$password!==''?password_hash($password,PASSWORD_DEFAULT):$old['password_hash'];
        $this->q('INSERT OR REPLACE INTO zw_editor_users VALUES(?,?,?,?)',[$name,$hash,$role,1+(int)($old['generation']??0)]);
        $this->q("UPDATE zw_editor_schedule SET state='paused',error='发布账号已调整' WHERE actor=? AND state='waiting'",[$name]);
        $this->log('账号调整',$name.' / '.$role);
        return ['ok'=>true];
    }

    private function approved(string $kind,int $id,int $rev): bool
    {
        return (bool)$this->q("SELECT 1 FROM zw_editor_flow WHERE kind=? AND doc_id=? AND revision=? AND state='approved'",[$kind,$id,$rev])->fetchColumn();
    }

    private function guardPublish(string $kind,int $id,int $rev): void
    {
        if (!in_array($this->role,['admin','publisher'],true)) throw new Problem('没有发布权限。',403);
        if (($this->role==='publisher' || $this->enabled('require_review')) && !$this->approved($kind,$id,$rev)) {
            throw new Problem('请先提交并审核当前版本。');
        }
    }

    public function change(string $kind,int $id,int $rev,string $action,array $data): array
    {
        if (!$this->role || ($this->role==='editor' && !in_array($action,['save','recover','discard'],true))) {
            throw new Problem('编辑只能改稿及提交审核。',403);
        }
        if (in_array($action,['trash','restore'],true) && $this->role!=='admin') throw new Problem('仅管理员可操作回收站。',403);
        return $this->atomic(function() use($kind,$id,$rev,$action,$data){
            if ($action==='publish') $this->guardPublish($kind,$id,$rev);
            $result=$this->editor($kind)->change($id,$rev,$action,$data,$this->actor,true);
            if ($result['revision']!==$rev) $this->log($action,"$kind #".$result['id'].' V'.$result['revision']);
            return $result;
        });
    }

    public function review(string $kind,int $id,int $rev,string $action,array $p): array
    {
        $scheduling=in_array($action,['schedule','cancel'],true);
        $this->requireAccess($scheduling?'schedule':'team',$action==='submit'?['editor','publisher','admin']:['publisher','admin']);
        return $this->atomic(function() use($kind,$id,$rev,$action,$p,$scheduling){
            $item=$this->editor($kind)->item($id);
            if (!$id || $item['revision']!==$rev || in_array($item['state'],['merged','trash'],true)) throw new Problem('版本或状态已变化，请刷新。');
            $note=trim($p['note']??'');
            if ($scheduling) {
                if ($action==='cancel') {
                    $q=$this->q("UPDATE zw_editor_schedule SET state='cancelled' WHERE kind=? AND doc_id=? AND id=? AND state='waiting'",[$kind,$id,(int)$p['task']]);
                    if (!$q->rowCount()) throw new Problem('该任务已不在等待状态。');
                } else {
                    $this->guardPublish($kind,$id,$rev);
                    $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$p['due']??'',new \DateTimeZone('Asia/Shanghai'));
                    if (!$date || $date->format('Y-m-d\TH:i')!==$p['due'] || $date->getTimestamp()<=time()) throw new Problem('请选择未来的北京时间。');
                    if (empty($p['privacy'])) throw new Problem('请确认公开范围。');
                    // Validate the exact publication in a savepoint, without exposing or pushing it.
                    $this->db->exec('SAVEPOINT rehearsal');
                    $this->editor($kind)->change($id,$rev,'publish',['privacy'=>'1','reason'=>$note],$this->actor,true);
                    $this->db->exec('ROLLBACK TO rehearsal');
                    $this->db->exec('RELEASE rehearsal');
                    $this->q("UPDATE zw_editor_schedule SET state='cancelled' WHERE kind=? AND doc_id=? AND state='waiting'",[$kind,$id]);
                    $this->q("INSERT INTO zw_editor_schedule(kind,doc_id,revision,due,state,actor,reason) VALUES(?,?,?,?,'waiting',?,?)",
                        [$kind,$id,$rev,$date->getTimestamp(),$this->actor,$note]);
                }
            } else {
                $state=['submit'=>'submitted','approve'=>'approved','return'=>'returned','revoke'=>'revoked'][$action]??null;
                $old=$this->q('SELECT state FROM zw_editor_flow WHERE kind=? AND doc_id=? AND revision=?',[$kind,$id,$rev])->fetchColumn();
                if (!$state || (in_array($action,['approve','return'],true) && $old!=='submitted')
                    || ($action==='revoke' && $old!=='approved') || ($action==='submit' && in_array($old,['submitted','approved'],true))) {
                    throw new Problem('审核状态不允许该操作。');
                }
                $this->q('INSERT OR REPLACE INTO zw_editor_flow VALUES(?,?,?,?,?,?,?)',[$kind,$id,$rev,$state,$note,$this->actor,time()]);
                $this->q("UPDATE zw_editor_schedule SET state='paused',error='审核状态变化' WHERE kind=? AND doc_id=? AND state='waiting'",[$kind,$id]);
            }
            $this->log($action,"$kind #$id V$rev");
            return ['ok'=>true];
        });
    }

    public function runDue(): array
    {
        $this->requireAccess('schedule',['admin','publisher']);
        $out=[];
        foreach ($this->q("SELECT id FROM zw_editor_schedule WHERE state='waiting' AND due<=? ORDER BY due LIMIT 30",[time()])->fetchAll() as $entry) {
            $task=$entry['id'];
            try {
                $row=$this->atomic(function() use($task){
                    $t=$this->q("SELECT * FROM zw_editor_schedule WHERE id=? AND state='waiting' AND due<=?",[$task,time()])->fetch();
                    if (!$t) return null;
                    $owner=new self($this->config,$t['actor']);
                    $owner->guardPublish($t['kind'],$t['doc_id'],$t['revision']);
                    $result=$this->editor($t['kind'])->change($t['doc_id'],$t['revision'],'publish',
                        ['privacy'=>'1','reason'=>$t['reason']],$t['actor'],true);
                    $this->q("UPDATE zw_editor_schedule SET state='done' WHERE id=?",[$task]);
                    $owner->log('定时发布','任务 #'.$task);
                    return $t+['push'=>$result['push']];
                });
                if ($row) $out[]=$row;
            } catch (\Throwable $e) {
                $error=$e instanceof \LogicException?$e->getMessage():'写入失败，请检查后重新排期。';
                $this->q("UPDATE zw_editor_schedule SET state='failed',error=? WHERE id=? AND state='waiting'",[$error,$task]);
                $this->log('定时发布','任务 #'.$task,$error);
            }
        }
        return $out;
    }

    public function overview(): array
    {
        $admin=$this->role==='admin';
        $parts=$this->q('SELECT * FROM zw_editor_blocks ORDER BY id DESC')->fetchAll();
        return [
            'users'=>$admin?$this->q('SELECT username,role FROM zw_editor_users ORDER BY username')->fetchAll():[],
            'flows'=>$this->q('SELECT * FROM zw_editor_flow ORDER BY changed DESC')->fetchAll(),
            'tasks'=>$this->q('SELECT id,kind,doc_id,revision,due,state,actor,error FROM zw_editor_schedule ORDER BY id DESC LIMIT 150')->fetchAll(),
            'blocks'=>$this->enabled('blocks')?$parts:[],
            'runs'=>$admin?$this->q('SELECT * FROM zw_editor_runs ORDER BY id DESC LIMIT 100')->fetchAll():[],
            'logs'=>$admin?$this->q('SELECT * FROM zw_editor_audit ORDER BY id DESC LIMIT 100')->fetchAll():[]
        ];
    }

    private function capture(string $kind,int $id): array
    {
        $table=$kind==='case'?'zw_cms_cases':'zw_cms_article';
        $row=$this->q("SELECT * FROM $table WHERE id=?",[$id])->fetch();
        if (!$row) throw new Problem('内容不存在。');
        unset($row['browse']);
        $work=$this->q('SELECT * FROM zw_editor_work WHERE kind=? AND doc_id=?',[$kind,$id])->fetch();
        $images=$this->q('SELECT token FROM zw_editor_images WHERE kind=? AND doc_id=? ORDER BY token',[$kind,$id])->fetchAll(\PDO::FETCH_COLUMN);
        return compact('row','work','images');
    }

    private function hash(array $state): string
    {
        return hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));
    }

    private function run(string $op): int
    {
        $this->q('INSERT INTO zw_editor_runs(operation,actor,created) VALUES(?,?,?)',[$op,$this->actor,time()]);
        return (int)$this->db->lastInsertId();
    }

    private function step(int $run,string $kind,int $id,?array $before,string $result,array $params=[]): void
    {
        $this->q('INSERT INTO zw_editor_steps VALUES(?,?,?,?,?,?,?)',[$run,$kind,$id,
            $before?json_encode($before,JSON_THROW_ON_ERROR):null,$before?$this->hash($this->capture($kind,$id)):null,
            $result,json_encode($params,JSON_THROW_ON_ERROR)]);
    }

    private function bump(string $kind,int $id,string $event): void
    {
        $editor=$this->editor($kind);
        $current=$editor->item($id);
        $rev=$current['revision']+1;
        $this->q('INSERT INTO zw_editor_work(kind,doc_id,revision,saved_at,published_at) VALUES(?,?,?,?,?)
            ON CONFLICT(kind,doc_id) DO UPDATE SET revision=excluded.revision,saved_at=excluded.saved_at',
            [$kind,$id,$rev,time(),$current['published']?:null]);
        $this->q('DELETE FROM zw_editor_flow WHERE kind=? AND doc_id=?',[$kind,$id]);
        $this->q("UPDATE zw_editor_schedule SET state='paused',error=? WHERE kind=? AND doc_id=? AND state='waiting'",[$event,$kind,$id]);
        $this->q('INSERT INTO zw_editor_history(kind,doc_id,revision,event,actor,payload,created) VALUES(?,?,?,?,?,?,?)',
            [$kind,$id,$rev,$event,$this->actor,json_encode($current['fields'],JSON_THROW_ON_ERROR),time()]);
    }

    public function steps(int $run): array
    {
        $this->requireAccessRun($run);
        return $this->q('SELECT kind,doc_id,outcome,request FROM zw_editor_steps WHERE run=?',[$run])->fetchAll();
    }

    private function requireAccessRun(int $run): string
    {
        $type=$this->q('SELECT operation FROM zw_editor_runs WHERE id=? AND restored=0',[$run])->fetchColumn();
        if (!$type) throw new Problem('批次不存在或已经撤销。');
        $this->requireAccess($type==='merge'?'merge':'batch',['admin']);
        return $type;
    }

    public function undo(int $run): array
    {
        return $this->atomic(function() use($run){
            $op=$this->requireAccessRun($run);
            $rows=$this->q('SELECT * FROM zw_editor_steps WHERE run=? AND after_hash IS NOT NULL',[$run])->fetchAll();
            if (!$rows) throw new Problem('没有可恢复的成功项。');
            foreach ($rows as $step) {
                $kind=$step['kind'];$id=(int)$step['doc_id'];
                $now=$this->capture($kind,$id);
                if ($this->hash($now)!==$step['after_hash']) throw new Problem("#$id 已变更，整批未恢复。");
                $before=json_decode($step['before_json'],true,512,JSON_THROW_ON_ERROR);
                $row=$before['row'];
                if (Publishing::resolve((string)$row['content'])!== (string)$row['content']) throw new Problem("公共资料已变化，不能恢复旧值。");
                if ($kind==='article' && !$row['status'] && $this->incoming($id)) throw new Problem('该文章已有跳转指向，不能下架。');
                $table=$kind==='article'?'zw_cms_article':'zw_cms_cases';
                $row['update_time']=time();
                $keys=implode('=?,',array_map(static fn($k)=>'"'.$k.'"',array_keys($row))).'=?';
                $this->q("UPDATE $table SET $keys WHERE id=?",array_merge(array_values($row),[$id]));
                $work=$before['work']?:[];
                $this->q('UPDATE zw_editor_work SET draft=?,published_at=?,pending=? WHERE kind=? AND doc_id=?',
                    [$work['draft']??null,$work['published_at']??null,$work['pending']??0,$kind,$id]);
                EditorImages::references($this->db,$kind,$id,array_map(static fn($token)=>EditorImages::PREFIX.$token,$before['images']));
                $this->bump($kind,$id,'恢复批次 #'.$run);
            }
            $this->q('UPDATE zw_editor_runs SET restored=1 WHERE id=?',[$run]);
            $this->log('批次恢复',"$op #$run");
            return ['ok'=>true];
        });
    }

    public function batch(string $kind,array $rows,string $op,array $data): array
    {
        $this->requireAccess('batch',['admin']);
        if (!in_array($op,['publish','offline','category'],true) || !$rows || count($rows)>20 || empty($data['confirm'])) throw new Problem('请确认选中的 1–20 项。');
        $editor=$this->editor($kind);
        $nav=(int)($data['nav']??0);
        $run=$this->run($op);$published=[];
        foreach ($rows as $key=>$rev) {
            $id=(int)$key;
            if (!$id || (string)$id!==(string)$key) throw new Problem('编号无效。');
            $spec=['revision'=>(int)$rev,'nav'=>$nav];
            try {
                $result=$this->atomic(function() use($id,$rev,$op,$kind,$data,$editor,$nav,$run,$spec){
                    $before=$this->capture($kind,$id);
                    $current=$editor->item($id);
                    if ($current['revision']!==(int)$rev) throw new Problem('版本已变化，请手动重新选择。');
                    if ($op==='category') {
                        if ($current['state']!=='live' || !in_array($nav,array_map('intval',array_column($editor->categories(),'id')),true)) throw new Problem('仅支持已发布无改稿内容，且须选有效栏目。');
                        if ($this->enabled('require_review')) throw new Problem('审核模式请逐篇分类后送审。');
                        $fields=$current['fields'];$fields['nav_id']=$nav;
                        $current=$editor->change($id,$rev,'save',$fields,$this->actor,true);
                    }
                    $action=$op==='offline'?'offline':'publish';
                    if ($action==='publish') $this->guardPublish($kind,$id,$current['revision']);
                    $result=$editor->change($id,$current['revision'],$action,$data,$this->actor,true);
                    $this->step($run,$kind,$id,$before,'成功',$spec);
                    return $result;
                });
                if ($result['push']) $published[]=['kind'=>$kind,'doc_id'=>$id,'push'=>true];
            } catch (\Throwable $e) {
                $this->step($run,$kind,$id,null,$e instanceof \LogicException?$e->getMessage():'写入失败',$spec);
            }
        }
        $this->log('批量'.$op,'#'.$run);
        return ['run'=>$run,'items'=>$this->steps($run),'published'=>$published];
    }

    private function incoming(int $id): bool
    {
        return (bool)$this->q("SELECT 1 FROM zw_cms_article WHERE target='merged_article' AND link=? AND delete_time IS NULL",["/detail/news$id.html"])->fetchColumn();
    }

    public function merge(array $selected,int $main,string $confirm): array
    {
        $this->requireAccess('merge',['admin']);
        return $this->atomic(function() use($selected,$main,$confirm){
            if (!$main || !isset($selected[$main]) || count($selected)<2 || count($selected)>20) throw new Problem('请选择主文和至少一篇旧文。');
            $editor=$this->editor('article');
            $items=[];$plan=[];
            foreach ($selected as $id=>$rev) {
                if (!is_int($id) || $id<=0) throw new Problem('仅可选择本站新闻编号。');
                $doc=$editor->item($id);
                if ($doc['state']!=='live' || (int)$rev!==$doc['revision']) throw new Problem("#$id 不是已发布的当前版本，或有未发布修改。");
                if ($id!==$main && $this->incoming($id)) throw new Problem("#$id 已有其他跳转指向，不能产生跳转链。");
                $items[]=['id'=>$id,'title'=>$doc['fields']['title'],'url'=>$editor->path($id),
                    'text'=>mb_substr(strip_tags(EditorContent::display($doc['fields']['content'])),0,300)];
                if ($id!==$main) $plan['article'][$id]=['status'=>0,'link'=>$editor->path($main),'target'=>'merged_article'];
            }
            unset($selected[$main]);
            $ids=implode('|',array_keys($selected));
            $pattern='~(\bhref\s*=\s*(?:["\']|&quot;|&#39;))(?:https?://(?:www\.)?zhiyuanbj\.cn)?/detail/news(?:'.$ids.')\.html(?=[?#"\']|&quot;|&#39;)~i';
            $links=[];
            foreach (['article'=>'article','case'=>'cases'] as $kind=>$table) {
                $sql="SELECT id,content FROM zw_cms_$table WHERE status=1 AND delete_time IS NULL AND content LIKE '%/detail/news%'";
                foreach ($this->db->query($sql) as $r) {
                    $id=(int)$r['id'];
                    if ($kind==='article' && isset($selected[$id])) continue;
                    $html=preg_replace($pattern,'$1'.$editor->path($main),$r['content'],-1,$count);
                    if (!$count) continue;
                    $plan[$kind][$id]=['content'=>$html];
                    $links[]="$kind #$id 更新 $count 处内链";
                }
            }
            $hash=$this->hash([$main,$selected,$items,$plan]);
            if (!$confirm) return compact('items','links','hash');
            if (!hash_equals($hash,$confirm)) throw new Problem('涉及页面已改变，请重新预览。');
            $run=$this->run('merge');
            foreach ($plan as $kind=>$changes) foreach ($changes as $id=>$fields) {
                $before=$this->capture($kind,$id);
                if (!empty($before['work']['draft'])) throw new Problem("$kind #$id 正在改稿，请先处理。");
                $table=$kind==='case'?'zw_cms_cases':'zw_cms_article';
                $set=implode('=?,',array_keys($fields)).'=?';
                $this->q("UPDATE $table SET $set,update_time=? WHERE id=?",array_merge(array_values($fields),[time(),$id]));
                $this->bump($kind,$id,'新闻合并 #'.$run);
                $this->step($run,$kind,$id,$before,'成功');
            }
            $this->log('新闻合并',"批次 #$run → 新闻 #$main");
            return ['run'=>$run];
        });
    }

    public static function markup(array $b,bool $dynamic): string
    {
        $escape=static fn($v)=>htmlspecialchars($v,ENT_QUOTES,'UTF-8');
        $mode=$dynamic?'live-'.(int)$b['block_id']:'fixed';
        $html='<section class="zy-block-'.$mode.'"><h3>'.$escape($b['name']).'</h3><p>'.$escape($b['body']).'</p>';
        if ($b['expires']) $html.='<p>有效期至：'.$escape($b['expires']).'</p>';
        if ($b['image']) $html.='<img src="'.$escape($b['image']).'" alt="'.$escape($b['name']).'">';
        return $html.'</section>';
    }

    public static function resolve(string $content): string
    {
        if (strpos($content,'zy-block-live-')===false) return $content;
        return preg_replace_callback('~<section class="zy-block-live-(\d+)">(?:(?!<section).)*?</section>~s',static function($hit){
            $q=Database::getInstance()->prepare('SELECT * FROM zw_editor_blocks WHERE block_id=? ORDER BY id DESC LIMIT 1');
            $q->execute([$hit[1]]);
            $block=$q->fetch();
            if (!$block) throw new Problem('公共资料不存在。');
            return self::markup($block,true);
        },$content);
    }

    public function block(array $p): array
    {
        $this->requireAccess('blocks',['admin']);
        return $this->atomic(function() use($p){
            $id=(int)($p['block_id']??0);
            $current=$this->q('SELECT * FROM zw_editor_blocks WHERE block_id=? ORDER BY id DESC LIMIT 1',[$id])->fetch();
            if ($id && !$current) throw new Problem('记录不存在。');
            $b=['block_id'=>$id];
            foreach (['category','name','body','image','expires'] as $field) $b[$field]=trim($p[$field]??'');
            if (!$b['name'] || (!$b['body'] && !$b['image'])) throw new Problem('请填写资料名称和内容。');
            if ($b['expires'] && date('Y-m-d',strtotime($b['expires']))!==$b['expires']) throw new Problem('有效期格式错误。');
            if ($b['image']) {
                if (!preg_match('~^/(?:upload|static)/~',$b['image'])) throw new Problem('二维码请用本站已公开的图片路径。');
                (new EditorImages($this->config['database']['database']))->check($b['image']);
            }
            $html=self::markup($b,true);
            $affected=[];$writes=[];
            if ($id) foreach (['article'=>'article','case'=>'cases'] as $kind=>$table) {
                $rows=$this->q("SELECT id,title,content FROM zw_cms_$table WHERE status=1 AND delete_time IS NULL AND instr(content,?)>0",['zy-block-live-'.$id.'"']);
                foreach ($rows as $r) {
                    $content=preg_replace_callback('~<section class="zy-block-live-'.$id.'">(?:(?!<section).)*?</section>~s',static fn()=>$html,$r['content'],-1,$count);
                    if (!$count) throw new Problem('组件结构已变更，请检查稿件 #'.$r['id']);
                    if ($content===$r['content']) continue;
                    $affected[]=['title'=>$r['title'],'url'=>$this->editor($kind)->path($r['id'])];
                    $writes[]=[$kind,$table,$r['id'],$content];
                }
            }
            $drafts=[];
            if ($id) {
                foreach ($this->q('SELECT kind,doc_id,draft,revision FROM zw_editor_work WHERE instr(draft,?)>0',['zy-block-live-'.$id]) as $r) {
                    $d=json_decode($r['draft'],true);
                    if (strpos($d['content'],'class="zy-block-live-'.$id.'"')===false) continue;
                    $drafts[]=$r;
                    $affected[]=['title'=>'草稿：'.$d['title'],'url'=>$r['kind'].'Edit?id='.$r['doc_id']];
                }
            }
            $hash=$this->hash([$current,$b,$writes,$drafts]);
            if (empty($p['hash'])) return ['before'=>$current,'after'=>$b,'affected'=>$affected,'hash'=>$hash];
            if (!hash_equals($hash,$p['hash'])) throw new Problem('引用或资料有变化，请重新预览。');
            $this->q('INSERT INTO zw_editor_blocks(block_id,category,name,body,image,expires,actor,created) VALUES(?,?,?,?,?,?,?,?)',
                array_merge(array_values($b),[$this->actor,time()]));
            $v=(int)$this->db->lastInsertId();
            if (!$id) $this->q('UPDATE zw_editor_blocks SET block_id=id WHERE id=?',[$v]);

            foreach ($writes as [$kind,$table,$doc,$content]) {
                $this->q("UPDATE zw_cms_$table SET content=?,update_time=? WHERE id=?",[$content,time(),$doc]);
                $this->bump($kind,$doc,'更新公共资料 #'.$id);
            }
            // Unpublished drafts may refer to this block even if their public version does not.
            if ($id) {

                foreach ($drafts as $r) {
                    $d=json_decode($r['draft'],true);
                    $fresh=self::resolve($d['content']);
                    if ($fresh===$d['content']) continue;
                    $d['content']=$fresh;
                    $this->q('UPDATE zw_editor_work SET draft=? WHERE kind=? AND doc_id=?',[json_encode($d),$r['kind'],$r['doc_id']]);
                    $this->bump($r['kind'],$r['doc_id'],'同步公共资料 #'.$id);
                }
            }
            $this->log('公共资料修订',"V$v 更新 ".count($writes).' 页');
            return ['ok'=>true];
        });
    }
}
