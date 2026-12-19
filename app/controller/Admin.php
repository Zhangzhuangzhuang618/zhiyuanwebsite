<?php
namespace app\controller;

use app\model\Database;
use app\service\BaiduUrlPush;
use app\service\Editorial;
use app\service\Publishing;
use app\service\EditorImages;

/**
 * 最小内容后台：基于当前 SQLite 表结构管理留言、新闻、案例、站点配置和上传文件。
 * 后台入口由 app.config.admin_path 决定，所有写操作使用 Session + CSRF 校验。
 */
class Admin extends BaseController
{
    private $pdo;
    private $path;

    public function __construct(array $config)
    {
        parent::__construct($config);
        $this->pdo = Database::getInstance();
        $this->path = '/' . trim((string)($config['app']['admin_path'] ?? 'webadmini'), '/');
        $this->startSession();
        header('Cache-Control: private, no-store');
    }

    public function login()
    {
        if ($this->isLoggedIn()) {
            $this->redirectTo('/dashboard');
        }

        $error = '';
        if ($this->isPost()) {
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $admin = $this->config['admin'] ?? [];
            $validUser = isset($admin['username']) && hash_equals((string)$admin['username'], $username);
            $validPassword = !empty($admin['password_hash']) && password_verify($password, $admin['password_hash']);
            $generation=0;
            if (!$validUser && !empty($this->config['workflow']['team'])) {
                $q=$this->pdo->prepare("SELECT * FROM zw_editor_users WHERE username=? AND role IN ('editor','publisher')");
                $q->execute([$username]);
                if ($user=$q->fetch()) {
                    $validUser=true;
                    $validPassword=password_verify($password,$user['password_hash']);
                    $generation=(int)$user['generation'];
                }
            }
            if ($validUser && $validPassword) {
                $_SESSION['editor_generation']=$generation;
                $_SESSION['zhiyuan_csrf']=bin2hex(random_bytes(32));
                session_regenerate_id(true);
                $_SESSION['zhiyuan_admin'] = true;
                $_SESSION['zhiyuan_admin_name'] = $username;
                $this->redirectTo('/dashboard');
            }
            $error = '账号或密码错误。';
        }

        $notice = $this->flash();
        $body = '<div class="login-card"><h1>志远搬家后台</h1><p>内容与线索管理</p>'
            . ($notice ? '<div class="notice success">' . $this->e($notice) . '</div>' : '')
            . ($error ? '<div class="notice error">' . $this->e($error) . '</div>' : '')
            . '<form method="post" action="' . $this->url('/login') . '">'
            . '<label>账号<input name="username" autocomplete="username" required autofocus></label>'
            . '<label>密码<input type="password" name="password" autocomplete="current-password" required></label>'
            . '<button class="primary" type="submit">登录后台</button></form></div>';
        $this->page('后台登录', $body, false);
    }

    public function logout()
    {
        $this->requireLogin();
        $this->requirePost();
        $this->verifyCsrf();
        $_SESSION = [];
        session_destroy();
        $this->startSession();
        $this->setFlash('已安全退出。');
        $this->redirectTo('/login');
    }

    public function dashboard()
    {
        $this->requireLogin();
        if ($this->role()!=='admin') $this->redirectTo('/workflow');
        $stats = [
            '待处理留言' => (int)$this->pdo->query('SELECT COUNT(*) FROM ' . $this->table('cms_message') . ' WHERE status = 0')->fetchColumn(),
            '新闻资讯' => (int)$this->pdo->query('SELECT COUNT(*) FROM ' . $this->table('cms_article') . ' WHERE status = 1 AND delete_time IS NULL')->fetchColumn(),
            '服务案例' => (int)$this->pdo->query('SELECT COUNT(*) FROM ' . $this->table('cms_cases') . ' WHERE status = 1 AND delete_time IS NULL')->fetchColumn(),
            '上传目录' => is_dir(UPLOAD_PATH) ? '可写' : '不存在',
        ];
        $cards = '';
        foreach ($stats as $label => $value) {
            $cards .= '<div class="stat"><strong>' . $this->e((string)$value) . '</strong><span>' . $this->e($label) . '</span></div>';
        }
        $messages = $this->pdo->query('SELECT id, title, phone, create_time FROM ' . $this->table('cms_message') . ' WHERE status = 0 ORDER BY id DESC LIMIT 8')->fetchAll();
        $rows = '';
        foreach ($messages as $message) {
            $rows .= '<tr><td>#' . (int)$message['id'] . '</td><td>' . $this->e($message['title']) . '</td><td>' . $this->e($message['phone']) . '</td><td>' . $this->e($this->formatTime($message['create_time'])) . '</td></tr>';
        }
        if ($rows === '') $rows = '<tr><td colspan="4" class="muted">暂无待处理留言。</td></tr>';
        $body = '<h1>工作台</h1><div class="stats">' . $cards . '</div><section class="panel"><div class="panel-head"><h2>待处理留言</h2><a href="' . $this->url('/messages') . '">查看全部</a></div><table><thead><tr><th>ID</th><th>主题</th><th>电话</th><th>提交时间</th></tr></thead><tbody>' . $rows . '</tbody></table></section>';
        $this->page('工作台', $body);
    }

    public function messages()
    {
        $this->requireLogin(); $this->onlyAdmin();
        $rows = $this->pdo->query('SELECT id, title, phone, email, content, ip, status, create_time FROM ' . $this->table('cms_message') . ' WHERE delete_time IS NULL ORDER BY id DESC LIMIT 100')->fetchAll();
        $html = '';
        foreach ($rows as $row) {
            $state = (int)$row['status'] === 1 ? '<span class="badge done">已处理</span>' : '<span class="badge pending">待处理</span>';
            $html .= '<tr><td>#' . (int)$row['id'] . '</td><td><strong>' . $this->e($row['title']) . '</strong><br><small>' . $this->e($row['phone']) . ($row['email'] ? ' · ' . $this->e($row['email']) : '') . '</small></td><td class="pre">' . $this->e($row['content']) . '</td><td>' . $state . '<br><small>' . $this->e($this->formatTime($row['create_time'])) . '<br>' . $this->e($row['ip']) . '</small></td><td>'
                . $this->postButton('/messageStatus', '标为' . ((int)$row['status'] === 1 ? '待处理' : '已处理'), ['id' => $row['id'], 'status' => (int)$row['status'] === 1 ? 0 : 1], 'secondary')
                . $this->postButton('/messageDelete', '删除', ['id' => $row['id']], 'danger', '确认删除这条留言？') . '</td></tr>';
        }
        if ($html === '') $html = '<tr><td colspan="5" class="muted">暂无留言。</td></tr>';
        $body = '<div class="title-row"><h1>留言与报价线索</h1><span class="muted">最多显示最近 100 条</span></div><section class="panel"><table><thead><tr><th>ID</th><th>客户</th><th>内容</th><th>状态</th><th>操作</th></tr></thead><tbody>' . $html . '</tbody></table></section>';
        $this->page('留言管理', $body);
    }

    public function messageStatus()
    {
        $this->requireLogin(); $this->onlyAdmin(); $this->requirePost(); $this->verifyCsrf();
        $stmt = $this->pdo->prepare('UPDATE ' . $this->table('cms_message') . ' SET status = ?, update_time = ? WHERE id = ?');
        $stmt->execute([(int)($_POST['status'] ?? 0), time(), (int)($_POST['id'] ?? 0)]);
        $this->setFlash('留言状态已更新。'); $this->redirectTo('/messages');
    }

    public function messageDelete()
    {
        $this->requireLogin(); $this->onlyAdmin(); $this->requirePost(); $this->verifyCsrf();
        $stmt = $this->pdo->prepare('UPDATE ' . $this->table('cms_message') . ' SET delete_time = ?, status = 0 WHERE id = ?');
        $stmt->execute([time(), (int)($_POST['id'] ?? 0)]);
        $this->setFlash('留言已删除。'); $this->redirectTo('/messages');
    }

    public function articles() { $this->contentList('article'); }
    public function articleEdit() { $this->contentEdit('article'); }
    public function articleSave() { $this->contentSave('article'); }
    public function articleDelete() { $this->contentSave('article','trash'); }
    public function casesManage() { $this->contentList('case'); }
    public function caseEdit() { $this->contentEdit('case'); }
    public function caseSave() { $this->contentSave('case'); }
    public function caseDelete() { $this->contentSave('case','trash'); }

    public function settings()
    {
        $this->requireLogin(); $this->onlyAdmin();
        $rows = $this->pdo->query("SELECT name, value, remark FROM " . $this->table('system_config') . " WHERE origin = 'web' ORDER BY sort ASC, id ASC")->fetchAll();
        $fields = '';
        foreach ($rows as $row) {
            $fields .= '<label><span>' . $this->e($row['remark'] ?: $row['name']) . '<small>' . $this->e($row['name']) . '</small></span><textarea name="config[' . $this->e($row['name']) . ']" rows="2">' . $this->e($row['value']) . '</textarea></label>';
        }
        $body = '<div class="title-row"><h1>站点基础配置</h1><span class="muted">保存后自动刷新前台配置缓存</span></div><form method="post" action="' . $this->url('/settingsSave') . '" class="panel edit-form">' . $this->csrfInput() . $fields . '<div class="form-actions"><button class="primary">保存配置</button></div></form>';
        $this->page('站点配置', $body);
    }

    public function settingsSave()
    {
        $this->requireLogin(); $this->onlyAdmin(); $this->requirePost(); $this->verifyCsrf();
        $allowed = $this->pdo->query("SELECT name FROM " . $this->table('system_config') . " WHERE origin = 'web'")->fetchAll(\PDO::FETCH_COLUMN);
        $input = $_POST['config'] ?? [];
        $stmt = $this->pdo->prepare('UPDATE ' . $this->table('system_config') . ' SET value = ?, update_time = ? WHERE name = ? AND origin = ?');
        foreach ($allowed as $name) {
            if (array_key_exists($name, $input)) $stmt->execute([(string)$input[$name], time(), $name, 'web']);
        }
        $this->clearConfigCache(); $this->setFlash('站点配置已保存。'); $this->redirectTo('/settings');
    }

    public function upload()
    {
        $this->requireLogin(); $this->onlyAdmin(); $this->requirePost(); $this->verifyCsrf();
        $returnTo = (string)($_POST['return_to'] ?? '/articles');
        $path = $this->storeImageUpload('image', $returnTo);
        if (!$path) $this->fail('请选择一个有效文件。', $returnTo);
        $this->setFlash('上传完成，图片地址：' . $path); $this->redirectTo($returnTo);
    }

    public function caseImageUpload()
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->isLoggedIn()) $this->uploadFailure('登录已过期，请重新登录。', '', true, 401);
        if (!$this->isPost()) $this->uploadFailure('仅支持 POST 请求。', '', true, 405);
        if (!hash_equals((string)($_SESSION['zhiyuan_csrf'] ?? ''), (string)($_POST['_csrf'] ?? ''))) {
            $this->uploadFailure('页面验证已过期，请刷新后重试。', '', true, 403);
        }
        $path = $this->storeImageUpload('image', '', true);
        if (!$path) $this->uploadFailure('请选择图片。', '', true);
        echo json_encode(['url' => $path], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function uploadFailure($message, $returnTo, $json, $status = 422)
    {
        error_log('Admin image upload failed: ' . $message);
        if (!$json) {
            $this->fail($message, $returnTo);
        }
        http_response_code($status);
        echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function contentUrl(string $path): string
    {
        return !empty($this->config['app']['editor_test'])
            ? 'http://127.0.0.1:' . (int)$_SERVER['SERVER_PORT'] . $path
            : $this->siteUrl($path);
    }

    private function editorial(string $kind): Editorial
    {
        if (!$this->pdo->query("SELECT 1 FROM sqlite_master WHERE name='zw_editor_flow'")->fetchColumn()) {
            http_response_code(503);
            exit('编辑台尚未初始化。请先备份数据库并执行 scripts/migrate-editor.php。');
        }
        return new Editorial($kind,$this->config['database']['database']);
    }

    private function editorAccess(bool $write): void
    {
        header('Cache-Control: private, no-store');
        if (!$this->isLoggedIn()) $this->json(['error'=>'请在新窗口登录后重试，当前稿件会保留。'],401);
        if ($write) {
            if (!$this->isPost()) $this->json(['error'=>'仅支持 POST 请求'],405);
            if (!hash_equals($_SESSION['zhiyuan_csrf'], (string)($_POST['_csrf'] ?? ''))) {
                $this->json(['error'=>'登录状态已变化，请重试。'],403);
            }
        }
    }

    public function assets()
    {
        $this->editorAccess(true);
        if ($this->role()==='editor' && in_array($_POST['op']??'', ['approve','archive'],true)) $this->json(['error'=>'需要审核发布权限。'],403);
        try {
            $this->json(EditorImages::library($_POST));
        } catch (\InvalidArgumentException $e) { $this->json(['error'=>$e->getMessage()],422); }
    }

    public function publicationCheck()
    {
        $this->editorAccess(false);
        try {
            $kind=$_GET['kind']??'';
            $doc=$this->editorial($kind)->item((int)($_GET['id']??0));
            if ($doc['revision']!==(int)($_GET['revision']??-1)) $this->json(['error'=>'版本已变化，请重新检查。'],409);
            $this->json(\app\service\PublicationReview::review($kind,$doc['id'],$doc['fields']));
        } catch (\InvalidArgumentException $e) { $this->json(['error'=>$e->getMessage()],422); }
    }


    private function publishing(): Publishing
    {
        return new Publishing($this->config,$_SESSION['zhiyuan_admin_name']??'');
    }

    private function role(): string
    {
        return Publishing::role($this->config,$_SESSION['zhiyuan_admin_name']??'',$_SESSION['editor_generation']??0);
    }

    private function onlyAdmin(): void
    {
        if ($this->role()!=='admin') $this->json(['error'=>'仅管理员可操作。'],403);
    }

    public function workflow()
    {
        $this->requireLogin();
        $workflow=$this->publishing();
        $role=$this->role();
        ob_start();
        include VIEW_PATH.'admin/workflow.php';
        $this->page('发布协作',ob_get_clean());
    }

    public function workAction()
    {
        $this->editorAccess(true);
        $w=$this->publishing();
        $p=$_POST;
        $op=$p['op']??'';
        $id=(int)($p['id']??0);
        $kind=$p['kind']??'article';
        $rev=(int)($p['revision']??-1);
        $rows=$p['rows']??[];
        try {
            switch ($op) {
                case 'overview': $out=$w->overview();break;
                case 'account': $out=$w->account($p);break;
                case 'batch': $out=$w->batch($kind,$rows,$p['action']??'',$p);break;
                case 'steps': $out=['items'=>$w->steps($id)];break;
                case 'undo':
                    if (empty($p['confirm'])) throw new \InvalidArgumentException('请先确认批次。');
                    $out=$w->undo($id);break;
                case 'merge': $out=$w->merge($rows,$id,$p['hash']??'');break;
                case 'block': $out=$w->block($p);break;
                case 'tick':
                    if (empty($this->config['app']['editor_test'])) throw new \InvalidArgumentException('请使用服务器调度。',403);
                    $out=['published'=>$w->runDue()];break;
                default: $out=$w->review($kind,$id,$rev,$op,$p);
            }
            if (isset($out['published']) || $op==='undo' || (in_array($op,['merge','block']) && !empty($p['hash']))) $this->clearContentCache();
            foreach ($out['published']??[] as $row) {
                if ($row['push']) (new BaiduUrlPush($this->config['baidu_push']??[]))->submit($this->siteUrl($this->editorial($row['kind'])->path($row['doc_id'])));
            }
            unset($out['published']);
            $this->json($out);
        } catch (\Throwable $e) {
            $reason=$e instanceof \LogicException?$e->getMessage():'执行失败，请核对数据库和记录状态。';
            $w->log($op,"$kind #$id",$reason);
            $this->json(['error'=>$reason],$e->getCode()===403?403:422);
        }
    }

    public function editorSession()
    {
        $this->editorAccess(false);
        $this->json(['csrf'=>$_SESSION['zhiyuan_csrf']]);
    }

    private function contentList($kind)
    {
        $this->requireLogin();
        $editor = $this->editorial($kind);
        $filter = array_intersect_key($_GET,array_flip(['id','q','stage','nav_id','from','to','page']));
        $filter = array_filter($filter,'is_string');
        $results = $editor->listing($filter);
        $navs = array_column($editor->categories(),'title','id');
        $label = $kind === 'case' ? '服务案例' : '新闻资讯';
        $back = $kind === 'case' ? '/casesManage' : '/articles';
        ob_start();
        include VIEW_PATH . 'admin/content_list.php';
        $this->page($label,ob_get_clean());
    }

    private function contentEdit($kind)
    {
        $this->requireLogin();
        $editor = $this->editorial($kind);
        $id = (int)($_GET['id'] ?? 0);
        $back = $kind === 'case' ? '/casesManage' : '/articles';
        try {
            $record = $editor->item($id);
            if (in_array($record['state'],['trash','merged'],true)) throw new \InvalidArgumentException('该记录不能直接编辑。');
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage(),$back);
        }
        $label = $kind === 'case' ? '服务案例' : '新闻资讯';
        $item = $record['fields'];
        $navs = $editor->categories();
        $record['url'] = $id ? $this->contentUrl($editor->path($id)) : '';
        $uploadUrl = $this->url('/caseImageUpload');
        $query = http_build_query(array_intersect_key($_GET,array_flip(['q','stage','nav_id','from','to','page'])));
        if (!empty($_GET['filter_id'])) $query .= '&id=' . (int)$_GET['filter_id'];
        $backUrl = $this->url($back) . ($query ? '?' . ltrim($query,'&') : '');
        ob_start();
        include VIEW_PATH . 'admin/content_edit.php';
        $this->page('编辑'.$label,ob_get_clean());
    }

    public function contentPreview()
    {
        $this->editorAccess(false);
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'none'; base-uri 'none'");
        $kind = $_GET['kind'] ?? '';
        $id = (int)($_GET['id'] ?? 0);
        try {
            $editor = $this->editorial($kind);
            $detail = $editor->preview($id,(int)($_GET['revision'] ?? -1));
        } catch (\LogicException $e) {
            http_response_code($e->getCode() === 409 ? 409 : 422);
            echo $this->e($e->getMessage());
            return;
        }
        session_write_close();
        $_SERVER['REQUEST_URI'] = $editor->path($id);
        ob_start();
        if ($kind === 'case') (new Cases($this->config))->renderCase($detail);
        else (new News($this->config))->renderArticle($detail);
        $html = ob_get_clean();
        echo str_replace('</head>','<style>.wow{visibility:visible!important;opacity:1!important}a{pointer-events:none}</style></head>',$html);
    }

    public function contentHistory()
    {
        $this->editorAccess(false);
        $id = (int)($_GET['id'] ?? 0);
        try {
            $editor = $this->editorial($_GET['kind'] ?? '');
            $this->json(['record'=>$editor->item($id),'history'=>$editor->history($id,(int)($_GET['version'] ?? 0))]);
        } catch (\InvalidArgumentException $e) { $this->json(['error'=>$e->getMessage()],422); }
    }

    private function contentSave($kind, $forced = null)
    {
        $this->editorAccess(true);
        $editor = $this->editorial($kind);
        $action = $forced ?? ($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        try {
            $record = $this->publishing()->change($kind,$id,(int)($_POST['revision'] ?? -1),$action,$_POST);
        } catch (\DomainException $e) {
            $this->json(['error'=>$e->getMessage(),'current'=>$editor->item($id)],409);
        } catch (\InvalidArgumentException $e) {
            $this->publishing()->log($action,"$kind #$id",$e->getMessage());
            $this->json(['error'=>$e->getMessage()],$e->getCode()===403?403:422);
        } catch (\Throwable $e) {
            error_log('Content update failed: '.$kind.' #'.$id.' '.get_class($e));
            $this->json(['error'=>'写入失败，原稿未覆盖。请保留此页面并重试。'],500);
        }
        $record['url'] = $this->contentUrl($editor->path($record['id']));
        if ($record['invalidate']) $this->clearContentCache();
        if ($record['push']) {
            $push = (new BaiduUrlPush($this->config['baidu_push'] ?? []))->submit($record['url']);
            if ($push['attempted']) $record['notice'] = $push['success'] ? '百度推送成功。' : '百度推送未成功，内容已正常发布。';
        }
        if ($action === 'publish') {
            $label = $kind === 'case' ? '服务案例' : '新闻资讯';
            $this->setFlash($label . ' #' . $record['id'] . ' 发布成功。' . ($record['notice'] ?? ''));
        }
        $this->json($record);
    }

    private function page($title, $body, $withNav = true)
    {
        $flash = $this->flash();
        $nav = '';
        if ($withNav) {
            $nav = '<aside><a class="brand" href="' . $this->url('/dashboard') . '">志远搬家后台</a><a href="' . $this->url('/dashboard') . '">工作台</a><a href="' . $this->url('/messages') . '">留言线索</a><a href="' . $this->url('/articles') . '">新闻资讯</a><a href="' . $this->url('/casesManage') . '">服务案例</a><a href="' . $this->url('/settings') . '">站点配置</a><form method="post" action="' . $this->url('/logout') . '">' . $this->csrfInput() . '<button class="logout">退出登录</button></form></aside>';
        }
        if (!empty($this->config['app']['editor_test']) && $withNav) {
            $body = '<div class="notice success">本机试用环境，操作仅写入测试库，不会发布到官网。</div>' . $body;
        }
        if ($withNav) {
            $nav=str_replace('<form method="post"', '<a href="'.$this->url('/workflow').'">发布协作</a><form method="post"',$nav);
            if ($this->role()!=='admin') $nav=preg_replace('~<a href="[^"]+">(?:站点配置|留言线索)</a>~','',$nav);
        }
        $notice = $flash ? '<div class="notice success">' . $this->e($flash) . '</div>' : '';
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $this->e($title) . ' - 志远搬家后台</title><style>' . $this->styles() . '</style></head><body class="' . ($withNav ? '' : 'login') . '">' . $nav . '<main>' . $notice . $body . '</main></body></html>';
    }

    private function styles()
    {
        return '*,*:before,*:after{box-sizing:border-box}body{margin:0;background:#f5f7fa;color:#263238;font:14px/1.55 "Microsoft YaHei",Arial,sans-serif}body:not(.login){display:flex}aside{position:fixed;width:220px;min-height:100vh;background:#18232f;padding:18px 12px;color:#d9e1e8}aside a{display:block;color:#d9e1e8;text-decoration:none;padding:10px 12px;border-radius:6px;margin:3px 0}aside a:hover{background:#25394d}.brand{font-size:17px;font-weight:700;color:#fff!important;margin-bottom:16px!important}main{width:calc(100% - 220px);margin-left:220px;max-width:1500px;padding:32px}h1{margin:0 0 22px;font-size:26px}h2{font-size:17px;margin:0}.title-row,.panel-head{display:flex;justify-content:space-between;align-items:center;gap:12px}.panel{background:#fff;border:1px solid #e4e8ed;border-radius:10px;padding:20px;box-shadow:0 1px 3px #18232f0d}.panel-head{margin-bottom:14px}.stats{display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:14px;margin-bottom:20px}.stat{background:#fff;border-radius:10px;border:1px solid #e4e8ed;padding:18px}.stat strong{font-size:28px;color:#e5382d;display:block}.stat span,.muted,small{color:#73808c}table{width:100%;border-collapse:collapse;background:#fff}th,td{padding:10px;border:1px solid #e4e8ed;text-align:left;vertical-align:top}th{background:#eef4f8;color:#36556e}.pre{white-space:pre-wrap;max-width:420px}.thumb{width:72px;height:52px;object-fit:cover;border-radius:4px}.preview{max-width:240px;max-height:160px;border:1px solid #e4e8ed}.badge{display:inline-block;padding:2px 7px;border-radius:10px;font-size:12px}.done{background:#e6f6ed;color:#16803b}.pending{background:#fff4dd;color:#a56300}.button,button{display:inline-block;border:0;border-radius:5px;padding:8px 12px;cursor:pointer;font:inherit;text-decoration:none;margin:2px}.primary{background:#e5382d;color:#fff}.secondary{background:#edf2f5;color:#335}.danger{background:#fff0f0;color:#c9362b}.inline{display:inline}.edit-form label{display:block;margin-bottom:14px;font-weight:600}.edit-form label>span{display:block;margin-bottom:5px}.edit-form label small{display:block;font-weight:400}.edit-form input,.edit-form textarea,.edit-form select,.login-card input{display:block;width:100%;margin-top:5px;padding:9px;border:1px solid #cfd8df;border-radius:5px;font:inherit}.edit-form textarea{resize:vertical}.two-cols{display:grid;grid-template-columns:1fr 1fr;gap:16px}.form-actions{margin-top:20px;border-top:1px solid #e4e8ed;padding-top:16px}.upload{margin-top:18px}.notice{padding:10px 12px;border-radius:6px;margin-bottom:16px}.success{background:#e9f8ef;color:#19713b}.error{background:#fff0f0;color:#b52b24}.logout{background:transparent;color:#b9c7d3;padding:10px 12px}.login{display:grid;min-height:100vh;place-items:center;background:linear-gradient(135deg,#172431,#2d5a7a)}.login-card{width:min(400px,calc(100% - 32px));padding:32px;background:#fff;border-radius:12px;box-shadow:0 16px 42px #0004}.login-card h1{margin-bottom:2px}.login-card p{margin:0 0 20px;color:#73808c}.login-card label{display:block;margin:14px 0;font-weight:600}.login-card button{width:100%;margin:8px 0 0}@media(max-width:800px){aside{position:static;width:100%;min-height:0}body:not(.login){display:block}main{width:100%;margin:0;padding:16px}.stats{grid-template-columns:1fr 1fr}.two-cols{grid-template-columns:1fr}.panel{overflow:auto}table{min-width:680px}}';
    }

    private function storeImageUpload($field, $returnTo, $json = false)
    {
        if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
        if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
            $code = (int)$_FILES[$field]['error'];
            $message = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? '图片超过服务器单张上传限制（' . ini_get('upload_max_filesize') . '）。'
                : ($code === UPLOAD_ERR_PARTIAL ? '图片上传不完整，请重试。' : '图片上传失败（错误码 ' . $code . '）。');
            $this->uploadFailure($message, $returnTo, $json);
        }
        $file = $_FILES[$field];
        $maxSize = (int)($this->config['upload']['max_size'] ?? 10485760);
        if ($file['size'] > $maxSize) $this->uploadFailure('图片超过允许大小。', $returnTo, $json);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']); finfo_close($finfo);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime])) $this->uploadFailure('仅支持 JPG、PNG、GIF、WEBP 图片。', $returnTo, $json);
        if (!@getimagesize($file['tmp_name'])) $this->uploadFailure('图片文件损坏。', $returnTo, $json);
        if ($json) {
            try {
                return (new EditorImages($this->config['database']['database']))->store($file['tmp_name'],$file['name']);
            } catch (\RuntimeException $e) { $this->uploadFailure($e->getMessage(),'',true,500); }
        }
        $day = date('Ymd'); $directory = rtrim(UPLOAD_PATH, '/\\') . DIRECTORY_SEPARATOR . $day;
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) $this->uploadFailure('上传目录无法创建。', $returnTo, $json);
        $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $name)) $this->uploadFailure('图片保存失败。', $returnTo, $json);
        return '/upload/' . $day . '/' . $name;
    }

    private function startSession()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name(!empty($this->config['app']['editor_test']) ? 'zy_editor_test' : 'zhiyuan_admin_session');
            session_start();
        }
        if (empty($_SESSION['zhiyuan_csrf'])) $_SESSION['zhiyuan_csrf'] = bin2hex(random_bytes(32));
    }
    private function isLoggedIn() { return !empty($_SESSION['zhiyuan_admin']) && $this->role()!==''; }
    private function requireLogin() { if (!$this->isLoggedIn()) { $this->setFlash('请先登录后台。'); $this->redirectTo('/login'); } }
    private function requirePost() { if (!$this->isPost()) { http_response_code(405); exit('仅支持 POST 请求'); } }
    private function isPost() { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
    private function verifyCsrf() { if (!hash_equals((string)($_SESSION['zhiyuan_csrf'] ?? ''), (string)($_POST['_csrf'] ?? ''))) { http_response_code(403); exit('CSRF 校验失败'); } }
    private function csrfInput() { return '<input type="hidden" name="_csrf" value="' . $this->e($_SESSION['zhiyuan_csrf']) . '">'; }
    private function url($suffix = '') { return $this->path . $suffix; }
    private function redirectTo($suffix) { header('Location: ' . $this->url($suffix)); exit; }
    private function setFlash($message) { $_SESSION['zhiyuan_admin_flash'] = $message; }
    private function flash() { $message = $_SESSION['zhiyuan_admin_flash'] ?? ''; unset($_SESSION['zhiyuan_admin_flash']); return $message; }
    private function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
    private function table($name) { return Database::table($name); }
    private function formatTime($value) { if (!$value) return '-'; return is_numeric($value) ? date('Y-m-d H:i', (int)$value) : (string)$value; }
    private function clearConfigCache() { $file = RUNTIME_PATH . 'cache/config_' . __LANG__ . '.php'; if (is_file($file)) unlink($file); }
    private function clearContentCache() { foreach (glob(RUNTIME_PATH . 'cache/*.php') ?: [] as $file) { if (strpos(basename($file), 'config_') !== 0) @unlink($file); } }
    private function fail($message, $returnTo) { $this->setFlash($message); $this->redirectTo($returnTo); }
    private function postButton($action, $label, array $fields, $class, $confirm = '') { $html = '<form class="inline" method="post" action="' . $this->url($action) . '"' . ($confirm ? ' onsubmit="return confirm(\'' . $this->e($confirm) . '\')"' : '') . '>' . $this->csrfInput(); foreach ($fields as $name => $value) $html .= '<input type="hidden" name="' . $this->e($name) . '" value="' . $this->e($value) . '">'; return $html . '<button class="' . $this->e($class) . '">' . $this->e($label) . '</button></form>'; }
}
