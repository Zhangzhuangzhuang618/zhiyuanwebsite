<?php
namespace app\service;

use app\model\Database;

/** One SQLite write transaction per edit. Only publish can replace the public fields. */
final class Editorial
{
    private $db;
    private $kind;
    private $table;
    private $work;
    private $history;
    private $images;

    public function __construct(string $kind, string $database)
    {
        if (!in_array($kind, ['article','case'], true)) throw new \InvalidArgumentException('内容类型错误。');
        $this->db = Database::getInstance();
        $this->kind = $kind;
        $this->table = Database::table($kind === 'article' ? 'cms_article' : 'cms_cases');
        $this->work = Database::table('editor_work');
        $this->history = Database::table('editor_history');
        $this->images = new EditorImages($database);
    }

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    public function categories(): array
    {
        $nav = Database::table('cms_nav');
        return $this->query("SELECT id,title,pid FROM $nav WHERE status=1 AND url_model=? ORDER BY sort,id",
            [$this->kind === 'article' ? 'news' : 'cases'])->fetchAll();
    }

    public function path(int $id): string
    {
        return ($this->kind === 'article' ? '/detail/news' : '/detail_cases') . $id . '.html';
    }

    private function from(): string
    {
        return "$this->table c LEFT JOIN $this->work w ON w.doc_id=c.id AND w.kind='$this->kind'";
    }

    private function stateExpression(): string
    {
        return "CASE WHEN c.target='merged_article' THEN 'merged' WHEN c.delete_time IS NOT NULL THEN 'trash'
            WHEN c.status=1 AND w.draft IS NOT NULL THEN 'changed' WHEN c.status=1 THEN 'live'
            WHEN w.published_at>0 THEN 'offline' ELSE 'draft' END";
    }

    public function item(int $id): array
    {
        if (!$id) return ['id'=>0,'revision'=>0,'state'=>'draft','fields'=>EditorContent::fields([]),'live'=>null,'pending'=>0,'saved'=>0,'published'=>0];
        $row = $this->query("SELECT c.*,w.revision,w.draft,w.saved_at,w.pending,w.published_at," . $this->stateExpression()
            . " AS display_state FROM " . $this->from() . " WHERE c.id=?",[$id])->fetch();
        if (!$row) throw new \InvalidArgumentException('内容不存在。');
        $live = EditorContent::fields($row);
        $draft = $row['draft'] !== null ? json_decode($row['draft'],true,512,JSON_THROW_ON_ERROR) : null;
        if ($this->kind === 'case' && empty($row['editor_seo'])) {
            foreach (['seo_title','seo_content'] as $key) {
                if ($draft && !isset($draft['share_image']) && $draft[$key] === $live[$key]) $draft[$key] = '';
                $live[$key] = '';
            }
        }
        return [
            'id'=>$id, 'revision'=>(int)$row['revision'], 'state'=>$row['display_state'],
            'fields'=>$draft !== null ? EditorContent::fields($draft) : $live,
            'live'=>(int)$row['status'] === 1 && $row['delete_time'] === null ? $live : null,
            'saved'=>(int)$row['saved_at'], 'pending'=>(int)$row['pending'],
            'published'=>(int)($row['published_at'] ?? ($row['status'] ? ($row['create_time'] ?: $row['update_time'] ?: 1) : 0)),
            'updated'=>(int)$row['update_time']
        ];
    }

    public function listing(array $filter): array
    {
        $draft = static fn($key) => "coalesce(json_extract(w.draft,'$.$key'),c.$key)";
        $source = "(SELECT c.id,c.title AS old_title,c.sketch AS old_sketch,c.content AS old_content,
            coalesce(w.revision,0) AS revision, coalesce(w.saved_at,cast(coalesce(nullif(c.update_time,''),c.create_time) AS INTEGER)) AS stamp,
            " . $draft('title') . " AS title," . $draft('sketch') . " AS sketch," . $draft('content') . " AS content,"
            . $draft('nav_id') . " AS nav_id," . $draft('image') . " AS image," . $this->stateExpression()
            . " AS stage FROM " . $this->from() . ") s";
        $where = []; $args = [];
        foreach (['id','nav_id','stage'] as $key) {
            if (!empty($filter[$key])) { $where[] = $key === 'stage' ? "s.stage=?" : "s.$key=CAST(? AS INTEGER)"; $args[] = $filter[$key]; }
        }
        if (empty($filter['stage'])) $where[] = "stage <> 'trash'";
        if (!empty($filter['from'])) { $where[] = 'stamp>=CAST(? AS INTEGER)'; $args[] = strtotime($filter['from']); }
        if (!empty($filter['to'])) { $where[] = 'stamp<CAST(? AS INTEGER)'; $args[] = strtotime($filter['to'].' +1 day'); }
        $term = trim($filter['q'] ?? '');
        if ($term !== '') {
            $where[] = "instr(lower(coalesce(title,'')||char(10)||coalesce(sketch,'')||char(10)||coalesce(content,'')||char(10)||
                coalesce(old_title,'')||char(10)||coalesce(old_sketch,'')||char(10)||coalesce(old_content,'')),lower(?)) > 0";
            $args[] = $term;
        }
        $sql = " FROM $source WHERE " . implode(' AND ', $where);
        $total = (int)$this->query('SELECT count(*)' . $sql,$args)->fetchColumn();
        $pages = max(1,(int)ceil($total / 20));
        $page = min($pages, max(1,(int)($filter['page'] ?? 1)));
        $rows = $this->query('SELECT id,revision,stage,stamp,title,image,sketch,nav_id' . $sql
            . ' ORDER BY stamp DESC,id DESC LIMIT 20 OFFSET ' . (($page-1)*20), $args)->fetchAll();
        return compact('rows','total','page','pages');
    }

    public function history(int $id, int $version = 0): array
    {
        $args = [$this->kind,$id];
        $cols = "id,revision,event,actor,created,(SELECT reason FROM zw_editor_reviews r
            WHERE r.kind=$this->history.kind AND r.doc_id=$this->history.doc_id
            AND r.revision=$this->history.revision AND event='发布') AS reason";
        if ($version) { $cols .= ',payload'; $args[] = $version; }
        $rows = $this->query("SELECT $cols FROM $this->history WHERE kind=? AND doc_id=?"
            . ($version ? ' AND id=?' : '') . ' ORDER BY id DESC', $args)->fetchAll();
        if (!$version) return $rows;
        if (!$rows) throw new \InvalidArgumentException('没有找到此版本。');
        return EditorContent::fields(json_decode($rows[0]['payload'],true,512,JSON_THROW_ON_ERROR));
    }

    private function snapshot(int $id, int $rev, string $event, string $actor, array $fields, int $time): void
    {
        $this->query("INSERT INTO $this->history(kind,doc_id,revision,event,actor,payload,created) VALUES(?,?,?,?,?,?,?)",
            [$this->kind,$id,$rev,$event,$actor,json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$time]);
    }

    private function baseline(int $id, array $row): void
    {
        if ($this->query("SELECT 1 FROM $this->history WHERE kind=? AND doc_id=? LIMIT 1",[$this->kind,$id])->fetchColumn()) return;
        $actor = '原后台';
        if ($this->kind === 'article') {
            $receipts = Database::table('geo_publish_receipts');
            if ($this->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?",[$receipts])->fetchColumn()
                && $this->query("SELECT 1 FROM $receipts WHERE article_id=?",[$id])->fetchColumn()) $actor = 'GEO Content OS';
        }
        if ($this->kind === 'case' && empty($row['editor_seo'])) $row['seo_title']=$row['seo_content']='';
        $this->snapshot($id,0,'初始版本',$actor,EditorContent::fields($row),(int)($row['update_time'] ?: $row['create_time']));
    }

    public function change(int $id, int $expected, string $action, array $input, string $actor, bool $nested=false): array
    {
        if ($expected < 0 || $id < 0 || (!$id && $action !== 'save')) throw new \InvalidArgumentException('请重新载入稿件。');
        if (!$nested) $this->db->exec('BEGIN IMMEDIATE');
        try {
            $now = time();
            $new = !$id;
            if ($new) {
                $id = (int)$this->query("SELECT coalesce(max(id),0)+1 FROM $this->table")->fetchColumn();
                // Reserve the public ID without copying draft fields to the public table.
                $this->query("INSERT INTO $this->table (id,status,state,states,create_time,update_time,browse,lang)
                    VALUES (?,0,1,1,0,0,0,'zh-cn')",[$id]);
            }
            $current = $this->item($id);
            if ($current['revision'] !== $expected) throw new \DomainException('稿件已在其他窗口更新，未覆盖。',409);
            if ($current['state'] === 'merged') throw new \InvalidArgumentException('已合并新闻不能重新发布。');
            if (($current['state'] === 'trash') !== ($action === 'restore')) throw new \InvalidArgumentException('请先核对回收站状态。');
            $row = $this->query("SELECT * FROM $this->table WHERE id=?",[$id])->fetch();

            if (!$new && !$expected && $action!=='save') $this->baseline($id,$row);
            $rev = $expected+1;
            $fields = $current['fields'];
            $live = $current['live'];
            $published = $current['published'];
            $pending = $current['pending'];
            $invalidate = $push = false;
            if ($action === 'save') {
                if (array_diff(EditorContent::FIELDS,array_keys($input))) throw new \InvalidArgumentException('表单不完整，未保存。');
                $fields = EditorContent::fields($input);
                $fields['content']=Publishing::resolve($fields['content']);
                $pending = (int)!empty($input['pending']);
                if (!$new && !$expected && ($current['fields']!==$fields || $current['pending']!==$pending)) $this->baseline($id,$row);
                if ($current['fields']['content'] !== '' && !preg_match('/[^\s\x{00a0}\x{200b}\x{feff}]/u',html_entity_decode(strip_tags($fields['content']),ENT_QUOTES,'UTF-8'))
                    && $fields['content'] !== $current['fields']['content']) {
                    $this->snapshot($id,$expected,'清空前备份',$actor,$current['fields'],$now);
                }
            } elseif ($action === 'recover' || $action === 'discard') {
                if (empty($input['confirm'])) throw new \InvalidArgumentException('请先确认恢复操作。');
                $target = $action === 'discard' ? $live : $this->history($id,(int)($input['version'] ?? 0));
                if (!$target || ($action === 'recover' && empty($input['version']))) throw new \InvalidArgumentException('没有可恢复的版本。');
                if ($fields !== $live) $this->snapshot($id,$expected,'替换前备份',$actor,$fields,$now);
                $fields = $target;
                $fields['content']=Publishing::resolve($fields['content']);
                $pending = 0;
            } elseif ($action === 'publish') {
                if (($input['privacy'] ?? '') !== '1') throw new \InvalidArgumentException('请核对客户隐私和公开范围。');
                if ($pending) throw new \InvalidArgumentException('仍有图片未就绪。');
                if ($fields['content']!==Publishing::resolve($fields['content'])) throw new \InvalidArgumentException('公共资料已变化，请重新保存。');
                $fields['title'] = trim($fields['title']);
                if ($fields['title'] === '') throw new \InvalidArgumentException('标题不能为空。');
                $navs = array_column($this->categories(),null,'id');
                if (!isset($navs[$fields['nav_id']])) throw new \InvalidArgumentException('请选择有效栏目。');
                [$fields,$sources] = EditorContent::prepare($fields,$this->kind,$this->images,$published ? EditorContent::fields($row) : null);
                if ($live === $fields) throw new \InvalidArgumentException('没有需要发布的修改。');
                $review=PublicationReview::review($this->kind,$id,$fields);
                if ($review['notes']) {
                    $reason=trim($input['reason']??'');
                    if ($reason==='') throw new \InvalidArgumentException('有待核实内容，请检查并填写保留原因。');
                    $this->query('INSERT INTO zw_editor_reviews(kind,doc_id,revision,reason,actor,reviewed) VALUES(?,?,?,?,?,?)',
                        [$this->kind,$id,$rev,mb_substr($reason,0,500),$actor,$now]);
                }
                $push = !$live;
                $published = $published ?: $now;
                $updated = $fields === EditorContent::fields($row) && $current['updated'] ? $current['updated'] : $now;
                $data = $fields + ['status'=>1, 'state'=>1, 'states'=>1, 'nav_pid'=>$navs[$fields['nav_id']]['pid'],
                    'create_time'=>$published,'update_time'=>$updated];
                if ($this->kind === 'case') $data['editor_seo']=1;
                $sets = implode('=?,',array_keys($data)) . '=?';
                $this->query("UPDATE $this->table SET $sets WHERE id=?",array_merge(array_values($data),[$id]));
                EditorImages::references($this->db,$this->kind,$id,$sources);
                $this->snapshot($id,$rev,'发布',$actor,$fields,$now);
                $live = $fields;
                $invalidate = true;
            } elseif (in_array($action,['offline','trash','restore'],true)) {
                if (empty($input['confirm'])) throw new \InvalidArgumentException('请确认操作。');
                if ($action === 'offline' && !$live) throw new \InvalidArgumentException('这篇内容未上线。');
                if ($this->kind === 'article' && $this->query("SELECT 1 FROM $this->table WHERE target='merged_article'
                    AND link=? AND delete_time IS NULL",[$this->path($id)])->fetchColumn()) {
                    throw new \InvalidArgumentException('有合并新闻指向此文，请先调整跳转。');
                }
                $this->query("UPDATE $this->table SET status=0,delete_time=? WHERE id=?",[$action==='trash'?$now:null,$id]);
                EditorImages::references($this->db,$this->kind,$id,[]);
                $this->snapshot($id,$rev,['offline'=>'下架','trash'=>'移入回收站','restore'=>'恢复未公开稿'][$action],$actor,$fields,$now);
                $invalidate = true;
                $live = null;
            } else throw new \InvalidArgumentException('未知操作。');

            if (!$new && $action==='save' && $fields===$current['fields'] && $pending===$current['pending']) {
                if (!$nested) $this->db->exec('COMMIT');
                return $current+compact('invalidate','push');
            }
            $this->query("UPDATE zw_editor_schedule SET state='paused',error='稿件已变更' WHERE kind=? AND doc_id=? AND state='waiting'",[$this->kind,$id]);
            $this->query("DELETE FROM zw_editor_flow WHERE kind=? AND doc_id=?",[$this->kind,$id]);
            $draft = ($fields === $live && !$pending) ? null : json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $this->query("INSERT OR REPLACE INTO $this->work(kind,doc_id,revision,draft,saved_at,published_at,pending)
                VALUES(?,?,?,?,?,?,?)",[$this->kind,$id,$rev,$draft,$now,$published,$pending]);
            $result = $this->item($id);
            if (!$nested) $this->db->exec('COMMIT');
            return $result + compact('invalidate','push');
        } catch (\Throwable $e) {
            if (!$nested) $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    public function preview(int $id, int $revision): array
    {
        $doc = $this->item($id);
        if ($doc['revision'] !== $revision || in_array($doc['state'],['trash','merged'],true)) {
            throw new \DomainException('预览已过期，请重新预览。',409);
        }
        [$data] = EditorContent::prepare($doc['fields'],$this->kind,$this->images,$doc['live'],true);
        return $data + ['id'=>$id,'editor_seo'=>1,'create_time'=>$doc['published'] ?: time(),'update_time'=>$doc['saved'] ?: $doc['updated']];
    }
}
