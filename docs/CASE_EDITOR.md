# 志远发布后台

新闻与案例使用同一编辑台。沿用志远的管理员、登录路径、站点配置和推送配置，不复制其他站点的数据库、素材或凭据。

## 升级

1. 先在数据库副本上演练。检查 PHP CLI 与 PHP-FPM 都有 PDO SQLite、DOM、fileinfo、mbstring、GD（支持 WebP），SQLite 支持 JSON 函数。站点使用 `zw_` 表前缀。
2. 暂停后台、接口和定时任务写入。备份当前代码、配置、SQLite 一致性快照、`public/upload/` 和数据库同级的 `editor-media/`，验证备份可读。
3. 部署代码和静态资源，保留本站 `app/config/site.php` 和数据文件。用实际库路径执行 `php scripts/migrate-editor.php /绝对路径/志远.sqlite`。脚本依次应用 006、007、008，可重复执行。不要在正式站使用开发库覆盖线上库。
4. Web 根目录指向 `public/`。PHP 运行账号需要写入数据库及所在目录、`editor-media/`、上传和运行目录。`/content-image/` 经 PHP 校验后返回图片，不直接映射到私有目录。后台、预览和私有图片不可使用公共缓存。
5. 清理旧页面缓存，复核登录、现有新闻和案例、草稿隔离、预览和图片显示，再恢复写入。回退须先暂停写入，保留升级后新增的稿件和素材，再按同一时间点恢复代码、配置、数据库和媒体。

## 编辑与发布

- 列表「预览」只读；「编辑」支持自动存草稿、历史版本、全文预览和对比线上版。发布成功返回列表。草稿不替换线上版本。
- 可导入 Markdown 或 Word（.docx）。在导入预览中核对标题与正文、摘要和 SEO 建议，已手填字段保留。发布前检查报价、公司名称、联系方式、授权和敏感信息。
- 素材库的新图保存在私有目录。确认有权公开、核准图片并发布引用后才对外可见。旧上传文件继续保留。

## 可选协作

按 `app/config/site.example.php` 的 `workflow` 配置逐项开启，默认关闭。不启用时保留管理员直接发布。

- `team`：多账号与审核；`require_review`：管理员也需审核，须配合 team。
- `blocks`：公共资料，可选固定快照或跟随更新。修改动态资料可能改变已发布内容。
- `batch`：批量管理与批次恢复；`merge`：人工选定主新闻并合并旧入口，需先手动整理正文。
- `schedule`：定时发布。还需由站点运行账号每分钟执行 `php /项目绝对路径/scripts/publish-due.php`，按北京时间运行。停用前核对待发任务。

## 隔离测试

```sh
php tests/EditorialTest.php
php tests/WorkflowTest.php
php tests/BaiduUrlPushTest.php
php tests/GeoNewsPublisherTest.php
php tests/GeoPublishHttpTest.php
node tests/AdminCaseEditorTest.cjs
node tests/AdminCaseEditorTest.cjs --toolbar --webkit
node tests/EditorToolsTest.cjs
node tests/EditorToolsTest.cjs --word --webkit
node tests/WorkflowTest.cjs
```

浏览器测试使用临时 SQLite 和独立会话，需要本机 Chrome、Playwright 和对应的 WebKit；可用 `PLAYWRIGHT_MODULE` 指定模块路径。
