<?php
// Synthetic legacy schema and content. No site configuration, customer records or live database required.
$db->exec(<<<'SQL'
CREATE TABLE zw_system_config (id INTEGER, name TEXT, "group" TEXT, origin TEXT, value TEXT, type TEXT, remark TEXT, required INTEGER, tip TEXT, sort INTEGER, create_time INTEGER, update_time INTEGER, status INTEGER, lang TEXT);
CREATE TABLE zw_cms_nav (id INTEGER, pid INTEGER, d_pid INTEGER, title TEXT, subtitle TEXT, seo_title TEXT, seo_keyword TEXT, seo_content TEXT, content TEXT, info TEXT, url_model TEXT, type TEXT, icon TEXT, href TEXT, params TEXT, country_id TEXT, target TEXT, image TEXT, sort INTEGER, status INTEGER, state INTEGER, states INTEGER, remark TEXT, create_time INTEGER, update_time INTEGER, delete_time INTEGER, allow_delete INTEGER, view TEXT, lang TEXT);
CREATE TABLE zw_cms_product (id INTEGER, title TEXT, subtitle TEXT, content TEXT, sketch TEXT, info TEXT, open INTEGER, link TEXT, seo_title TEXT, seo_keyword TEXT, seo_content TEXT, image TEXT, images TEXT, nav_id INTEGER, nav_pid INTEGER, country_id TEXT, sort INTEGER, create_time TEXT, update_time TEXT, delete_time TEXT, status INTEGER, state INTEGER, states INTEGER, top_status INTEGER, browse INTEGER, model TEXT, target TEXT, language INTEGER, rand INTEGER, lang TEXT);
CREATE TABLE zw_cms_article (id INTEGER, title TEXT, subtitle TEXT, content TEXT, sketch TEXT, seo_title TEXT, seo_keyword TEXT, seo_content TEXT, image TEXT, create_time TEXT, update_time TEXT, delete_time TEXT, nav_id INTEGER, nav_pid INTEGER, browse INTEGER, sort INTEGER, status INTEGER, state INTEGER, states INTEGER, model TEXT, type TEXT, link TEXT, target TEXT, rand INTEGER, lang TEXT);
CREATE TABLE zw_cms_cases (id INTEGER, title TEXT, subtitle TEXT, content TEXT, model TEXT, nav_id INTEGER, nav_pid INTEGER, link TEXT, status INTEGER, state INTEGER, states INTEGER, info TEXT, sketch TEXT, seo_title TEXT, seo_keyword TEXT, seo_content TEXT, image TEXT, photo TEXT, file TEXT, create_time TEXT, update_time TEXT, delete_time TEXT, browse INTEGER, target TEXT, sort INTEGER, rand INTEGER, lang TEXT);
CREATE TABLE zw_cms_banner (id INTEGER, title TEXT, url TEXT, image TEXT, content TEXT, sort INTEGER, class TEXT, create_time INTEGER, update_time INTEGER, delete_time INTEGER, language INTEGER, status INTEGER, rand INTEGER, lang TEXT);
CREATE TABLE zw_cms_expand (id INTEGER, pid INTEGER, title TEXT, subtitle TEXT, sketch TEXT, image TEXT, photo TEXT, icon1 TEXT, icon2 TEXT, file TEXT, content TEXT, link TEXT, type TEXT, label TEXT, status INTEGER, product_id INTEGER, cases_id INTEGER, model TEXT, language INTEGER, create_time INTEGER, update_time INTEGER, delete_time INTEGER, allow_delete INTEGER, sort INTEGER, lang TEXT);
CREATE TABLE zw_cms_message (id INTEGER, title TEXT, phone TEXT, email TEXT, nuit TEXT, address TEXT, create_time INTEGER, update_time INTEGER, delete_time INTEGER, sex INTEGER, content TEXT, status INTEGER, ip TEXT, rand INTEGER, lang TEXT);

INSERT INTO zw_system_config (name,value,origin) VALUES
    ('company_name','广州志远搬家服务有限公司','web'), ('web_domain','www.zhiyuanbj.cn','web');
INSERT INTO zw_cms_nav (id,pid,title,url_model,status,state,states,sort,href,target,image) VALUES
    (6,0,'服务案例','cases',1,1,1,1,'','',''),
    (7,0,'新闻资讯','news',1,1,1,2,'','',''),
    (9,6,'同城服务','cases',1,1,1,3,'','',''),
    (10,6,'跨市服务','cases',1,1,1,4,'','',''),
    (11,7,'搬家百科','news',1,1,1,5,'','',''),
    (12,7,'搬家心得','news',1,1,1,6,'','','');
INSERT INTO zw_cms_cases (id,title,content,status,nav_id,create_time,update_time,sort,browse)
VALUES (1,'旧案例','<p>原始正文</p>',1,9,1740000000,1740000000,1,0);
WITH RECURSIVE ids(id) AS (SELECT 1 UNION ALL SELECT id+1 FROM ids WHERE id<125)
INSERT INTO zw_cms_article (id,title,content,status,nav_id,create_time,update_time,sort,browse)
SELECT id,'示例资讯'||id,'<p>测试正文'||id||'</p>',1,11,1740000000,1740000000,1,0 FROM ids;
SQL
);
$db->exec(file_get_contents(dirname(__DIR__).'/database/migrations/001_geo_publish_api.sql'));
