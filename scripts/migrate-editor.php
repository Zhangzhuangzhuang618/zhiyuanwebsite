<?php
// php scripts/migrate-editor.php /absolute/path/site.sqlite
if (PHP_SAPI !== 'cli' || empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR,"Supply the path to an existing SQLite file.\n");exit(1);
}
$db = new PDO('sqlite:'.$argv[1], null, null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (!function_exists('imagewebp') || !class_exists('DOMDocument') || !$db->query("SELECT json_valid('{}')")->fetchColumn()) {
    throw new RuntimeException('Requires PHP GD/WebP, DOM and SQLite JSON.');
}
$db->exec(file_get_contents(__DIR__.'/../database/migrations/006_editor.sql'));
(require __DIR__.'/../database/migrations/007_editor_tools.php')($db);
$db->exec(file_get_contents(__DIR__.'/../database/migrations/008_workflow.sql'));
echo "Editor schema ready.\n";
