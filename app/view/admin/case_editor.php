<link rel="stylesheet" href="/static/admin/case-editor.css?v=4">
<section class="case-editor" data-limit="<?= (int)($this->config['upload']['max_size'] ?? 10485760) ?>" data-upload-url="<?= $this->e($uploadUrl) ?>">
    <strong><?= $label ?>正文</strong>
    <p class="muted">修改标题、对齐或列表，请在段落内点击；加粗、斜体或清除格式，请先选中文字。点击正文中的配图位置，再选“插入图片”，可一次选择多张。</p>
    <textarea name="content" class="case-source" rows="18" aria-label="<?= $label ?>正文 HTML"><?= $this->e($item['content'] ?? '') ?></textarea>
    <iframe class="case-canvas" title="<?= $label ?>正文可视化编辑" sandbox="allow-same-origin" hidden></iframe>
    <div class="case-toolbar" role="toolbar" aria-label="正文格式">
        <button type="button" data-command="formatBlock" data-value="p">段落</button>
        <button type="button" data-command="formatBlock" data-value="h2">小标题</button>
        <button type="button" data-command="formatBlock" data-value="h3">次级标题</button>
        <button type="button" data-command="bold">加粗</button>
        <button type="button" data-command="italic">斜体</button>
        <button type="button" data-command="formatBlock" data-value="blockquote">引用</button>
        <button type="button" data-command="justifyLeft">左对齐</button>
        <button type="button" data-command="justifyCenter">居中</button>
        <button type="button" data-command="justifyRight">右对齐</button>
        <button type="button" data-action="link">链接</button>
        <button type="button" data-command="insertHorizontalRule">分隔线</button>
        <button type="button" data-command="removeFormat">清除格式</button>
        <button type="button" data-action="plain" aria-pressed="false">纯文本粘贴</button>
        <button type="button" data-action="replace">查找替换</button>
        <button type="button" data-action="full">全屏</button>
        <button type="button" data-command="insertUnorderedList">项目列表</button>
        <button type="button" data-command="insertOrderedList">编号列表</button>
        <button type="button" data-action="image">插入图片</button>
        <button type="button" data-command="undo">撤销</button>
        <button type="button" data-command="redo">重做</button>
        <button type="button" data-action="source" aria-pressed="false">HTML 编辑</button>
        <button type="button" data-action="preview" aria-pressed="false">正文预览</button>
    </div>
    <div class="selected-image" hidden>
        <label>替代文字<input class="image-alt" type="text"></label>
        <label>图片说明<input class="image-caption" type="text"></label>
        <button type="button" data-action="up">上移</button>
        <button type="button" data-action="down">下移</button>
        <button type="button" data-action="change-image">替换图片</button>
        <button type="button" data-action="delete-image">删除图片</button>
    </div>
    <div class="case-image-panel" hidden>
        <small>JPG、PNG、GIF、WebP，单张不超过 <?= round(($this->config['upload']['max_size'] ?? 10485760)/1048576,1) ?> MB（服务器上限 <?= $this->e(ini_get('upload_max_filesize')) ?>）</small>
        <label>正文图片<input type="file" class="case-image-file" multiple accept="image/jpeg,image/png,image/gif,image/webp"></label>
        <div class="case-image-list"></div>
        <button type="button" data-action="upload">上传并插入</button>
        <button type="button" data-action="cancel-image">取消选图</button>
    </div>
    <dialog class="plain-dialog">
        <header>粘贴为纯文本<button type="button" class="plain-cancel">取消</button></header>
        <textarea rows="8" aria-label="粘贴纯文本" placeholder="在这里粘贴文字，保留换行，去掉原格式。"></textarea>
        <footer><button type="button" class="primary plain-insert">插入纯文本</button></footer>
    </dialog>
    <p class="case-editor-status" role="status" aria-live="polite"></p>
</section>
<script src="/static/admin/case-editor.js?v=11" defer></script>
