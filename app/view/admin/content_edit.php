<link rel="stylesheet" href="/static/home/css/case-article.css?v=2">
<link rel="stylesheet" href="/static/admin/studio.css?v=4">
<form class="edit-form studio" action="<?= $this->url('/'.$kind.'Save') ?>" method="post" data-kind="<?= $kind ?>"
    data-base="<?= $this->e($this->path) ?>" data-record="<?= $this->e(json_encode($record,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>">
    <?= $this->csrfInput() ?>
    <header class="studio-head">
        <div><a id="back-to-list" href="<?= $this->e($backUrl) ?>">‹ 返回列表</a>　志远搬家 / <?= $label ?> <b id="doc-id"></b>
            <div class="doc-info"><span id="stage"></span>　<span id="saved" role="status"></span></div>
        </div>
        <div>
            <button type="button" class="secondary" id="compare">对比线上版</button>
            <button type="button" class="secondary" id="view">整页预览</button>
            <button type="submit" class="secondary" id="save">存草稿</button>
            <button type="button" class="primary" id="publish">发布修改</button>
        </div>
    </header>
    <div id="update-note" role="alert" hidden></div>
    <noscript>编辑台需要启用 JavaScript 才能保存和预览。请启用后重新打开。</noscript>
    <div class="workspace">
        <section class="panel paper">
            <input aria-label="标题" name="title" value="<?= $this->e($item['title']) ?>" placeholder="请输入<?= $label ?>标题" autocomplete="off">
            <?php include VIEW_PATH . 'admin/case_editor.php'; ?>
            <div class="doc-info" id="counts"></div>
        </section>
        <section class="panel options">
            <h2>发布设置</h2>
            <div class="options-row">
                <label>栏目<select name="nav_id"><option value="0">请选择</option>
                <?php foreach ($navs as $nav): ?>
                    <option value="<?= (int)$nav['id'] ?>" <?= $item['nav_id']==(int)$nav['id']?'selected':'' ?>><?= $this->e($nav['title']) ?></option>
                <?php endforeach; ?></select></label>
                <label>排序<input type="number" name="sort" value="<?= $item['sort'] ?>"></label>
            </div>
            <label>列表摘要<textarea name="sketch" rows="4"><?= $this->e($item['sketch']) ?></textarea></label>
            <details open><summary>封面图片</summary>
                <img id="cover" alt="当前封面" hidden>
                <input name="image" aria-label="封面图片地址" value="<?= $this->e($item['image']) ?>" placeholder="本站图片路径">
                <input type="file" aria-label="上传封面" name="cover_image" accept="image/jpeg,image/png,image/webp,image/gif">
                <button class="secondary" type="button" id="choose">从正文选图</button>
                <button class="secondary" type="button" id="remove-cover">移除封面</button>
            </details>
            <details><summary>搜索与分享</summary>
            <?php foreach (['seo_title'=>'SEO 标题','seo_keyword'=>'SEO 关键词','seo_content'=>'SEO 描述'] as $name=>$text): ?>
                <label><?= $text ?><textarea name="<?= $name ?>" rows="2"><?= $this->e($item[$name]) ?></textarea></label>
            <?php endforeach; ?>
            <label>分享图地址<input name="share_image" value="<?= $this->e($item['share_image']??'') ?>" placeholder="默认使用封面"></label>
            <button id="share-pick" type="button" class="secondary">从素材库选分享图</button>
            <div id="search-sample"></div><small>搜索和分享示意，不代表实际展示或排名。</small>
            </details>
            <details open><summary>发布检查</summary><div id="checks"></div><button id="review-first" class="secondary" type="button">检查内容和内链</button></details>
            <details id="versions"><summary>历史版本</summary><div id="history"></div></details>
            <button type="button" class="danger" id="discard" hidden>放弃本次改稿</button>
            <a id="live" hidden target="_blank" rel="noopener">查看已发布页面 ↗</a>
        </section>
    </div>
</form>
<?php include VIEW_PATH.'admin/studio_modal.php'; ?>
<script src="/static/admin/word-import.js?v=2" defer></script>
<script src="/static/admin/editor-tools.js?v=4" defer></script>
<?php include VIEW_PATH.'admin/flow_controls.php'; ?>
