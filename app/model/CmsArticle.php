<?php
namespace app\model;

class CmsArticle extends BaseModel
{
    protected $table = 'cms_article';
    protected $readScope = 'status = 1 AND delete_time IS NULL';

    // Only a published article or a validated legacy redirect may resolve by URL.
    public function mergedTarget(int $id): ?string
    {
        $q = $this->connection->prepare("SELECT link FROM " . $this->table()
            . " WHERE id = ? AND target = 'merged_article' AND status = 0 AND delete_time IS NULL");
        $q->execute([$id]);
        $link = (string)$q->fetchColumn();
        if (!preg_match('#^/detail/news([1-9][0-9]*)\.html$#D', $link, $m) || (int)$m[1] === $id) return null;
        $main = $this->find((int)$m[1], 'target');
        return $main && $main['target'] !== 'merged_article' ? $link : null;
    }

    public function getListByNav(int $navId, int $page = 1, int $pageSize = 12): array
    {
        return $this->paginate(
            ['nav_id' => $navId, 'status' => 1],
            $page, $pageSize,
            'id, title, subtitle, sketch, image, link, target, nav_id, create_time, browse, seo_title, seo_keyword, seo_content'
        );
    }

    public function getLatest(int $limit = 6, int $navId = 0): array
    {
        $where = ['status' => 1];
        if ($navId > 0) $where['nav_id'] = $navId;
        return $this->select($where, 'id, title, sketch, image, link, target, create_time, browse', 'id DESC', $limit);
    }

    public function incrementBrowse(int $id): void
    {
        $sql = "UPDATE " . $this->table() . " SET browse = browse + 1 WHERE id = ?";
        $this->connection->prepare($sql)->execute([$id]);
    }

    public function getPrevNext(int $id, int $navId = 0): array
    {
        $result = ['prev' => null, 'next' => null];
        $where = $this->readScope;
        $params = [];
        if ($navId > 0) { $where .= ' AND nav_id = ?'; $params[] = $navId; }

        $sql = "SELECT id, title FROM " . $this->table() . " WHERE {$where} AND id < ? ORDER BY id DESC LIMIT 1";
        $stmt = $this->connection->prepare($sql);
        $stmt->execute(array_merge($params, [$id]));
        $result['prev'] = $stmt->fetch();

        $sql = "SELECT id, title FROM " . $this->table() . " WHERE {$where} AND id > ? ORDER BY id ASC LIMIT 1";
        $stmt = $this->connection->prepare($sql);
        $stmt->execute(array_merge($params, [$id]));
        $result['next'] = $stmt->fetch();

        return $result;
    }

    public function getRelated(int $navId, int $excludeId, int $limit = 8): array
    {
        $sql = 'SELECT id, title, link, target FROM ' . $this->table()
            . ' WHERE nav_id = ? AND id != ? AND status = 1 AND delete_time IS NULL ORDER BY id DESC LIMIT ?';
        $stmt = $this->connection->prepare($sql);
        $stmt->execute([$navId, $excludeId, $limit]);
        return $stmt->fetchAll();
    }
}
