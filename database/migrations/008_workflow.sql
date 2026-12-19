BEGIN IMMEDIATE;
CREATE TABLE IF NOT EXISTS zw_editor_users (
    username TEXT PRIMARY KEY, password_hash TEXT NOT NULL, role TEXT NOT NULL, generation INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS zw_editor_flow (
    kind TEXT NOT NULL, doc_id INTEGER NOT NULL, revision INTEGER NOT NULL,
    state TEXT NOT NULL, note TEXT NOT NULL, actor TEXT NOT NULL, changed INTEGER NOT NULL,
    PRIMARY KEY(kind,doc_id)
);
CREATE TABLE IF NOT EXISTS zw_editor_schedule (
    id INTEGER PRIMARY KEY, kind TEXT NOT NULL, doc_id INTEGER NOT NULL, revision INTEGER NOT NULL,
    due INTEGER NOT NULL, state TEXT NOT NULL, actor TEXT NOT NULL, reason TEXT NOT NULL, error TEXT NOT NULL DEFAULT ''
);
CREATE UNIQUE INDEX IF NOT EXISTS zw_editor_one_task ON zw_editor_schedule(kind,doc_id) WHERE state='waiting';
CREATE TABLE IF NOT EXISTS zw_editor_audit (
    id INTEGER PRIMARY KEY, actor TEXT NOT NULL, action TEXT NOT NULL, subject TEXT NOT NULL, result TEXT NOT NULL, created INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS zw_editor_blocks (
    id INTEGER PRIMARY KEY, block_id INTEGER, category TEXT NOT NULL, name TEXT NOT NULL,
    body TEXT NOT NULL, image TEXT NOT NULL, expires TEXT NOT NULL, actor TEXT NOT NULL, created INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS zw_editor_runs (
    id INTEGER PRIMARY KEY, operation TEXT NOT NULL, actor TEXT NOT NULL, created INTEGER NOT NULL, restored INTEGER DEFAULT 0
);
CREATE TABLE IF NOT EXISTS zw_editor_steps (
    run INTEGER NOT NULL, kind TEXT NOT NULL, doc_id INTEGER NOT NULL, before_json TEXT,
    after_hash TEXT, outcome TEXT NOT NULL, request TEXT NOT NULL, PRIMARY KEY(run,kind,doc_id)
);
COMMIT;
