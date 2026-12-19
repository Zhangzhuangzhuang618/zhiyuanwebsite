<?php
// Run after 006_editor.sql. Existing rows have no override and use their cover.
return static function (\PDO $db): void {
    $db->exec('BEGIN IMMEDIATE');
    try {
        foreach (['zw_cms_article','zw_cms_cases'] as $table) {
            $columns = $db->query("PRAGMA table_info($table)")->fetchAll(\PDO::FETCH_ASSOC);
            if (!in_array('share_image',array_column($columns,'name'),true)) {
                $db->exec("ALTER TABLE $table ADD COLUMN share_image TEXT NOT NULL DEFAULT ''");
            }
        }
        // Unused legacy case SEO fields often contain unrelated boilerplate.
        $caseFields=$db->query("PRAGMA table_info(zw_cms_cases)")->fetchAll(\PDO::FETCH_ASSOC);
        if (!in_array('editor_seo',array_column($caseFields,'name'),true)) {
            $db->exec("ALTER TABLE zw_cms_cases ADD COLUMN editor_seo INTEGER NOT NULL DEFAULT 0");
        }
        $db->exec("CREATE TABLE IF NOT EXISTS zw_editor_assets (
            token TEXT PRIMARY KEY, filename TEXT NOT NULL, service TEXT NOT NULL DEFAULT '',
            taken TEXT NOT NULL DEFAULT '', tags TEXT NOT NULL DEFAULT '', created INTEGER NOT NULL,
            approved INTEGER NOT NULL DEFAULT 0, archived INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS zw_editor_reviews (
            kind TEXT NOT NULL, doc_id INTEGER NOT NULL, revision INTEGER NOT NULL,
            reason TEXT NOT NULL, actor TEXT NOT NULL, reviewed INTEGER NOT NULL,
            PRIMARY KEY(kind, doc_id, revision)
        )");
        $db->exec('COMMIT');
    } catch (\Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
};
