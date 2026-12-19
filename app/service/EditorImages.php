<?php
namespace app\service;

use app\model\Database;

/** Editor uploads stay outside public/. Only a published reference makes a file public. */
final class EditorImages
{
    const PREFIX = '/content-image/';
    private $directory;

    public function __construct(string $database)
    {
        $this->directory = dirname($database) . '/editor-media';
    }

    public function path(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new \InvalidArgumentException('图片编号无效。');
        return $this->directory . '/' . $token;
    }

    public function store(string $tmp, string $filename): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('图片目录不可写。');
        }
        $token = bin2hex(random_bytes(16));
        [$w,$h] = getimagesize($tmp);
        if (!$w || !$h || $w*$h > 16000000) throw new \RuntimeException('图片超过 1600 万像素，请先缩小。');
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) throw new \RuntimeException('请启用 PHP GD 和 WebP。');
        $img = @imagecreatefromstring(file_get_contents($tmp));
        if (!$img) throw new \RuntimeException('图片解码失败。');
        if (function_exists('exif_read_data') && mime_content_type($tmp)==='image/jpeg') {
            $o = (@exif_read_data($tmp)['Orientation'] ?? 1);
            if (in_array($o,[2,4,5,7])) imageflip($img,IMG_FLIP_HORIZONTAL);
            $angle = [3=>180,4=>180,5=>90,6=>-90,7=>-90,8=>90][$o] ?? 0;
            if ($angle) $img = imagerotate($img,$angle,0);
        }
        // Only pixels survive: no EXIF location, thumbnails or original bitstream.
        if (!imageistruecolor($img)) imagepalettetotruecolor($img);
        if (!imagewebp($img,$this->path($token),90) || !@getimagesize($this->path($token))) {
            throw new \RuntimeException('图片写入失败。');
        }
        $db = Database::getInstance();
        $db->prepare('INSERT INTO zw_editor_assets(token,filename,created) VALUES (?,?,?)')
            ->execute([$token,mb_substr(basename($filename),0,180),time()]);
        return self::PREFIX . $token;
    }

    public static function usage(string $token): array
    {
        $db = Database::getInstance();
        $uses = [];
        foreach (['article'=>'article','case'=>'cases'] as $kind=>$table) {
            $q=$db->prepare("SELECT c.id,c.title,c.status,w.draft FROM zw_cms_$table c
                LEFT JOIN zw_editor_work w ON w.kind=? AND w.doc_id=c.id
                WHERE EXISTS(SELECT 1 FROM zw_editor_images i WHERE i.kind=? AND i.doc_id=c.id AND i.token=?)
                OR instr(w.draft,?)>0");
            $q->execute([$kind,$kind,$token,$token]);
            foreach ($q as $r) {
                $uses[] = ($kind==='case'?'案例':'新闻').' #'.$r['id'].' '.($r['title'] ?: (json_decode($r['draft']??'',true)['title'] ?? '未命名'));
            }
        }
        return $uses;
    }

    public static function library(array $input): array
    {
        $db=Database::getInstance();
        $action=$input['op']??'list';
        $token=$input['token']??'';
        if ($action==='list') {
            $where=['archived=0']; $args=[];
            foreach (['service','taken','tags','filename'] as $key) {
                $value=trim($input[$key]??'');
                if ($value==='') continue;
                $where[]="instr(lower($key),lower(?))>0";$args[]=$value;
            }
            $offset=max(0,(int)($input['page']??0))*24;
            $q=$db->prepare('SELECT * FROM zw_editor_assets WHERE '.implode(' AND ',$where)." ORDER BY created DESC,rowid DESC LIMIT 25 OFFSET $offset");
            $q->execute($args);
            return ['items'=>$q->fetchAll()];
        }
        $q=$db->prepare('SELECT * FROM zw_editor_assets WHERE token=?');
        $q->execute([$token]);
        if (!$asset=$q->fetch()) throw new \InvalidArgumentException('素材不存在。');
        $usage=self::usage($token);
        if ($action==='usage') return ['usage'=>$usage];
        if ($action==='edit') {
            $date=$input['taken']??'';
            if ($date!=='' && date('Y-m-d',strtotime($date))!==$date) throw new \InvalidArgumentException('拍摄日期无效。');
            $db->prepare('UPDATE zw_editor_assets SET service=?,taken=?,tags=? WHERE token=?')
                ->execute([mb_substr(trim($input['service']??''),0,80),$date,mb_substr(trim($input['tags']??''),0,180),$token]);
        } elseif ($action==='approve' && !empty($input['confirm']) && !$asset['archived']) {
            $db->prepare('UPDATE zw_editor_assets SET approved=1 WHERE token=?')->execute([$token]);
        } elseif ($action==='archive' && !empty($input['confirm'])) {
            if ($usage) throw new \InvalidArgumentException('请先移除引用：'.implode('；',$usage));
            $db->prepare('UPDATE zw_editor_assets SET archived=1 WHERE token=?')->execute([$token]);
        } else throw new \InvalidArgumentException('请先确认素材操作。');
        return ['ok'=>true];
    }

    public function check(string $url): void
    {
        // GEO articles use full public URLs; validate only local files, never fetch author input.
        $url = preg_replace('~^https://(?:www\.)?zhiyuanbj\.cn(?=/upload/)~i', '', $url);
        if (strpos($url, self::PREFIX) === 0) {
            $path = $this->path(substr($url, strlen(self::PREFIX)));
        } elseif (preg_match('~^/(?:upload|static)/[a-zA-Z0-9/_.-]+\.(?:png|gif|jpe?g|webp)$~iD', $url)
            && strpos($url, '..') === false) {
            $path = PUBLIC_PATH . ltrim($url,'/');
        } else {
            throw new \InvalidArgumentException('请上传本站图片，不支持外部图片或临时地址。');
        }
        if (!is_file($path) || !@getimagesize($path)) throw new \InvalidArgumentException('图片缺失，请重新上传或移除。');
    }

    public static function references(\PDO $db, string $kind, int $id, array $sources): void
    {
        $table = Database::table('editor_images');
        $db->prepare("DELETE FROM $table WHERE kind=? AND doc_id=?")->execute([$kind,$id]);
        $insert = $db->prepare("INSERT INTO $table (token,kind,doc_id) VALUES (?,?,?)");
        foreach (array_unique($sources) as $url) {
            if (strpos($url,self::PREFIX) === 0) {
                $token=substr($url,strlen(self::PREFIX));
                $q=$db->prepare('SELECT approved AND NOT archived FROM zw_editor_assets WHERE token=?');
                $q->execute([$token]);
                $allowed=$q->fetchColumn();
                if ($allowed!==false && !$allowed) throw new \InvalidArgumentException('有图片未核准或已移除，请先在素材库核对公开范围。');
                $insert->execute([$token,$kind,$id]);
            }
        }
    }
}
