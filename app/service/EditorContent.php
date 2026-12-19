<?php
namespace app\service;

final class EditorContent
{
    public const FIELDS = ['title','nav_id','sort','sketch','image','content','seo_title','seo_keyword','seo_content','share_image'];

    public static function fields(array $input): array
    {
        $out = [];
        foreach (self::FIELDS as $name) {
            $value = $input[$name] ?? '';
            if (!is_scalar($value)) throw new \InvalidArgumentException('字段格式不正确：' . $name);
            $out[$name] = in_array($name, ['sort','nav_id'], true) ? (int)$value : (string)$value;
        }
        return $out;
    }

    public static function display(string $html): string
    {
        // Decode only historical documents encoded in their entirety, never a modern caption.
        if (strpos($html, '<') === false && preg_match('/&lt;[a-z][a-z0-9]*(?:\s|&gt;)/i', $html)) {
            return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $html;
    }

    // Pasted paragraphs often mix supported typography with Office/browser-only CSS.
    private static function filterFormatting(string $css): string
    {
        $rules = explode(';',$css);
        foreach ($rules as $i => $rule) {
            if (trim($rule) === '') continue;
            $parts = explode(':',$rule,2);
            if (count($parts)!==2 || !preg_match('/^(text-(align|indent|decoration|wrap|wrap-mode)|font-(family|weight|size|style)|color|background(-color)?|white-space|line-height|letter-spacing|box-sizing|word-break|float|height|width|list-style|scrollbar-width|-webkit-font-smoothing|(?:border|padding|margin)(?:-(?:top|right|bottom|left|width|color|style))?)$/iD',trim($parts[0]))) {
                unset($rules[$i]);
                continue;
            }
            $value = preg_replace('/\brgba?\([\d.,%\s]+\)/i','',trim($parts[1]));
            if (!preg_match('/^[\p{L}\d\p{Zs}\s#%.,!"\x27-]*$/uD',$value)) unset($rules[$i]);
        }
        return implode(';',$rules);
    }

    /** Validate visual and HTML edits under the same rules. Serialize only approved markup. */
    public static function prepare(array $fields, string $kind, EditorImages $images, ?array $previous, bool $preview = false): array
    {
        $sources = [];
        foreach (['title','sketch','seo_title','seo_keyword','seo_content'] as $name) {
            if (strpos($fields[$name], '<') !== false) throw new \InvalidArgumentException('标题、摘要和搜索字段请使用纯文本。');
        }
        if ($fields['image'] !== '') {
            $images->check($fields['image']);
            $sources[] = $fields['image'];
        }
        if ($fields['share_image'] !== '') {
            $images->check($fields['share_image']);
            $sources[] = $fields['share_image'];
        }
        $original = $fields['content'];
        $html = self::display($original);
        $unchanged = $previous && $previous['content'] === $original;
        // Only a rewritten legacy body is normalized; summary-only edits retain the source verbatim.
        if (!$unchanged && $previous && preg_match('~<h1\b~i', self::display($previous['content']))) {
            $html = preg_replace('~<(/?)h1\b~i','<$1h2',$html);
        }
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $dom->getElementsByTagName('body')->item(0);
        $legacyImages = $legacyStyles = [];
        if ($previous) {
            $old = new \DOMDocument();
            $old->loadHTML('<meta charset="utf-8"><body>'.self::display($previous['content']).'</body>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
            foreach ($old->getElementsByTagName('*') as $oldNode) {
                if ($oldNode->hasAttribute('style')) $legacyStyles[$oldNode->getAttribute('style')] = true;
                if ($oldNode->nodeName === 'img') $legacyImages[$oldNode->getAttribute('src')] = true;
            }
        }
        $hasImage = false;
        foreach ($body->getElementsByTagName('*') as $node) {
            $tag = strtolower($node->nodeName);
            if ($tag === 'img') {
                $src = $node->getAttribute('src');
                // Historical UEditor / third-party URLs may be kept only on their original article.
                $legacy = $kind === 'article' && isset($legacyImages[$src])
                    && preg_match('~^(?:/ueditor/php/upload/image/|https?://)~i',$src);
                if (!$legacy) {
                    $images->check($src);
                    $sources[] = $src;
                    $hasImage = true;
                }
            }
            // An unmodified old article can contain inline formatting not offered by the new toolbar.
            if ($unchanged) continue;
            if (!in_array($tag,['p','div','span','h4','h5','h6','font','strong','b','em','i','u','s','br','h2','h3','ul','ol','li','hr',
                'blockquote','a','img','figure','figcaption','section','aside','pre','code','table','thead','tbody','tr','th','td'],true)) {
                throw new \InvalidArgumentException("正文中含不支持的标签 <$tag>，请检查 HTML 或使用纯文本粘贴。");
            }
            // Remove empty styles before iterating the live attribute list.
            if ($node->hasAttribute('style')) {
                $css = $node->getAttribute('style');
                if (!isset($legacyStyles[$css])) {
                    $filtered = self::filterFormatting($css);
                    if (trim($filtered, " ;\t\n\r") === '') $node->removeAttribute('style');
                    elseif ($filtered !== $css) $node->setAttribute('style', $filtered);
                }
            }
            foreach ($node->attributes as $attr) {
                $name = $attr->name;
                $value = $attr->value;
                if ($tag === 'th' && $name === 'scope' && in_array(strtolower($value), ['col','row','colgroup','rowgroup'], true)) continue;
                if ($name === 'id' && in_array($tag, ['h2','h3'], true) && preg_match('/^[a-z][a-z0-9_-]*$/iD', $value)) continue;
                if ($tag === 'img' && in_array($name,['src','alt','width','height','loading','decoding'],true)) continue;
                if ($tag === 'a' && $name === 'href' && preg_match('~^(?:https?://|/(?!/)|#|tel:|mailto:)[^\s\\\\]+$~iD',$value)) continue;
                if ($tag === 'a' && in_array($name,['target','rel'],true)) continue;
                if ($name === 'align' && in_array($value,['left','center','right','justify'],true)) continue;
                if ($name === 'style') continue;
                if (in_array($name,['class','valign','cellspacing','face','height','width'],true)
                    && preg_match('/^[\p{L}0-9\s_.%,-]+$/uD',$value)) continue;
                if ($name === 'title') continue;
                throw new \InvalidArgumentException("正文 <$tag> 的 $name 属性不受支持，请检查格式或链接。");
            }
        }
        if (!$preview && !preg_match('/[^\s\x{00a0}\x{200b}\x{feff}]/u', $body->textContent) && !($hasImage && $kind === 'case')) {
            throw new \InvalidArgumentException('正文为空，未发布。请填写正文或为案例插入有效图片。');
        }
        if (!$unchanged) {
            $safe = '';
            foreach ($body->childNodes as $child) $safe .= $dom->saveHTML($child);
            // Keep escaped text distinct from fully encoded legacy markup.
            $fields['content'] = strpos($safe,'<') === false ? '<p>' . $safe . '</p>' : $safe;
        }
        return [$fields, $sources];
    }
}
