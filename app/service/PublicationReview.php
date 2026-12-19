<?php
namespace app\service;

use app\model\Database;

/** Review only local, published material. Never send a draft to a third party. */
final class PublicationReview
{
    private static function plain(string $html): string
    {
        return trim(html_entity_decode(strip_tags(preg_replace('~</(?:p|li|div|h[1-6]|figcaption)>|<br\s*/?>~i',"\n",EditorContent::display($html))),ENT_QUOTES,'UTF-8'));
    }

    public static function review(string $kind,int $id,array $fields): array
    {
        $db=Database::getInstance();
        $notes=[];
        $body=self::plain($fields['content']);
        $rules=[
            '与志远站品牌不符，请核对公司名称或域名'=>'~众人搬家|zrbanjia\.com|盛源搬家~iu',
            '请对照客服电话 020-85627757、业务咨询 18924177677'=>'~(?<!\d)(?:1[3-9]\d{9}|0\d{2,3}[- ]?\d{7,8}|400[- ]?\d{3}[- ]?\d{4})(?!\d)~u',
            '核对居民套餐 380、469、569 元；工程报价或历史价格可说明后保留'=>'~(?<!\d)(?:350|800|1000|1200)\s*元~u',
            '请核对金额是否获准公开'=>'~(?:合同|中标|成交|项目|结算)(?:含税)?(?:总价|金额|价款|价|总额)?[：:约为人民币\s￥¥]*[\d,.，]+\s*万?元?~u',
            '住宅位置建议只写到区，请核对详细地址'=>'~[\p{Han}]{2,}(?:路|街|巷)\d+号|\d+(?:栋|单元|室)~u'
        ];
        foreach (['title'=>'标题','sketch'=>'摘要','content'=>'正文','seo_title'=>'搜索标题','seo_content'=>'搜索描述','seo_keyword'=>'关键词'] as $key=>$label) {
            $text=$key==='content'?$body:$fields[$key];
            foreach ($rules as $rule=>$pattern) {
                preg_match_all($pattern,$text,$matches,PREG_OFFSET_CAPTURE);
                foreach (array_slice($matches[0],0,6) as [$match,$pos]) {
                    if (in_array(preg_replace('/\D/','',$match),['02085627757','18924177677'],true)) continue;
                    $line=substr_count(substr($text,0,$pos),"\n")+1;
                    $notes[]=['field'=>$key,'text'=>"$label 第{$line}行「{$match}」：{$rule}"];
                }
            }
        }
        $parts=array_filter(array_map('trim',preg_split('/[。！？\n]+/u',$body)),static fn($s)=>mb_strlen($s)>=24);
        $titles=array_filter(array_map('trim',[$fields['title'],$fields['seo_title']]));
        foreach (['case'=>'cases','article'=>'article'] as $other=>$table) {
            $seo=$other==='case' ? "CASE WHEN editor_seo=1 THEN seo_title ELSE '' END" : "seo_title";
            $rows=$db->query("SELECT id,title,$seo AS seo_title,content FROM zw_cms_$table WHERE status=1 AND delete_time IS NULL");
            $matches=0;
            foreach ($rows as $row) {
                if ($kind===$other && (int)$row['id']===$id) continue;
                $hit=array_intersect($titles,[trim($row['title']??''),trim($row['seo_title']??'')]);
                $reason=$hit?'与已发布标题相同':null;
                if (!$hit && $parts) {
                    $original=self::plain($row['content']??'');
                    foreach ($parts as $part) {
                        if (strpos($original,$part)!==false) {
                            $reason='正文重复片段「'.mb_substr($part,0,36).'」';break;
                        }
                    }
                }
                if (!$reason) continue;
                $notes[]=['field'=>$hit?'title':'content','text'=>$reason.'：'.$row['title'],
                    'url'=>($other==='case'?'/detail_cases':'/detail/news').(int)$row['id'].'.html'];
                if (++$matches>=5) break;
            }
        }
        $links=[];
        foreach (['日式'=>'/detail/products15.html','报价'=>'/pricing.html','收费'=>'/pricing.html','钢琴'=>'/detail/products16.html',
            '工厂'=>'/detail/products17.html','办公室'=>'/detail/products2.html','资质'=>'/about/13.html'] as $word=>$url) {
            if (strpos($fields['title'].$body,$word)!==false && strpos($fields['content'],$url)===false) $links[$url]=$word.'服务说明';
        }
        $assets=[];
        preg_match_all('~/content-image/([a-f0-9]{32})~',$fields['content'].' '.$fields['image'].' '.$fields['share_image'],$tokens);
        $q=$db->prepare('SELECT token,filename,approved,archived FROM zw_editor_assets WHERE token=?');
        foreach (array_unique($tokens[1]) as $token) {
            $q->execute([$token]);
            if ($asset=$q->fetch()) $assets[]=$asset;
        }
        return compact('notes','links','assets');
    }
}
