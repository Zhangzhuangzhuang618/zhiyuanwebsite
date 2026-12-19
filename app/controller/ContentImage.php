<?php
namespace app\controller;

use app\model\Database;
use app\service\EditorImages;

final class ContentImage extends BaseController
{
    public function show(string $token)
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) { http_response_code(404); return; }
        $path = (new EditorImages($this->config['database']['database']))->path($token);
        $map = Database::table('editor_images');
        $db = Database::getInstance();
        $public = false;
        foreach (['article'=>'cms_article', 'case'=>'cms_cases'] as $kind => $table) {
            $q = $db->prepare("SELECT 1 FROM $map m JOIN " . Database::table($table)
                . " c ON m.doc_id=c.id WHERE m.token=? AND m.kind=? AND c.status=1 AND c.delete_time IS NULL LIMIT 1");
            $q->execute([$token, $kind]);
            if ($q->fetchColumn()) { $public = true; break; }
        }
        if (!$public) {
            $name = !empty($this->config['app']['editor_test']) ? 'zy_editor_test' : 'zhiyuan_admin_session';
            if (empty($_COOKIE[$name])) { http_response_code(404); return; }
            session_name($name);
            session_start(['read_and_close'=>true]);
            if (empty($_SESSION['zhiyuan_admin']) || !\app\service\Publishing::role($this->config,$_SESSION['zhiyuan_admin_name']??'',$_SESSION['editor_generation']??0)) { http_response_code(404); return; }
        }
        if (!is_file($path)) { http_response_code(404); return; }
        header('Content-Type: ' . mime_content_type($path));
        readfile($path);
    }
}
