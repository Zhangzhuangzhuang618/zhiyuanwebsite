-- Apply to the site's SQLite database in a maintenance window.
BEGIN IMMEDIATE;
CREATE UNIQUE INDEX IF NOT EXISTS zw_cms_cases_editor_id ON zw_cms_cases(id);
CREATE UNIQUE INDEX IF NOT EXISTS zw_cms_article_id_uq ON zw_cms_article(id);
CREATE TABLE IF NOT EXISTS zw_editor_work (
    kind TEXT NOT NULL, doc_id INTEGER NOT NULL, revision INTEGER NOT NULL,
    draft TEXT, saved_at INTEGER NOT NULL, published_at INTEGER, pending INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (kind,doc_id)
);
CREATE TABLE IF NOT EXISTS zw_editor_history (
    id INTEGER PRIMARY KEY, kind TEXT NOT NULL, doc_id INTEGER NOT NULL, revision INTEGER NOT NULL,
    event TEXT NOT NULL, actor TEXT NOT NULL, payload TEXT NOT NULL, created INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS zw_editor_versions ON zw_editor_history(kind,doc_id,id);
CREATE TABLE IF NOT EXISTS zw_editor_images (
    token TEXT NOT NULL, kind TEXT NOT NULL, doc_id INTEGER NOT NULL,
    PRIMARY KEY(token,kind,doc_id)
);
COMMIT;
