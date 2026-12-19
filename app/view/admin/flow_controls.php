<?php
$features=array_keys(array_filter($this->config['workflow']??[]));
?>
<link rel="stylesheet" href="/static/admin/workflow.css?v=1">
<div id="flow" data-url="<?= $this->e($this->url('/workAction')) ?>" data-role="<?= $this->role() ?>"
     data-features="<?= $this->e(implode(',',$features)) ?>" data-local="<?= (int)!empty($this->config['app']['editor_test']) ?>">
    <?= $this->csrfInput() ?>
</div>
<dialog id="flow-dialog"><header><h2></h2><button type="button">关闭</button></header><div class="flow-body"></div><footer></footer></dialog>
<script defer src="/static/admin/workflow.js?v=1"></script>
