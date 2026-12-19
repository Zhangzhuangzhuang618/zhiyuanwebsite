<?php
$stages = ['draft'=>'新草稿','live'=>'已发布','changed'=>'已发布，有修改','offline'=>'已下架','trash'=>'回收站','merged'=>'已合并'];
$search = fn($name) => $this->e($filter[$name] ?? '');
$link = fn($keys) => $this->e('?' . http_build_query($keys + $filter));
$edit = $this->url('/'.$kind.'Edit');
$newUrl = $edit . ($filter ? $link(['id'=>0, 'filter_id'=>$filter['id'] ?? '']) : '');
?>
<link rel="stylesheet" href="/static/admin/studio.css?v=4">
<div class="title-row"><h1><?= $label ?> <small><?= $results['total'] ?> 条</small></h1><a class="button primary" href="<?= $newUrl ?>">＋ 新增<?= $label ?></a></div>
<form class="filters panel" method="get">
    <input name="id" type="number" placeholder="编号" aria-label="编号" min="1" value="<?= $search('id') ?>">
    <input name="q" placeholder="搜索标题、摘要或正文" aria-label="关键词" value="<?= $search('q') ?>">
    <select aria-label="栏目" name="nav_id"><option value="">全部栏目</option>
        <?php foreach ($navs as $key=>$title): ?><option value="<?= (int)$key ?>" <?= $key==$search('nav_id')?'selected':'' ?>><?= $this->e($title) ?></option><?php endforeach; ?>
    </select>
    <select aria-label="状态" name="stage"><option value="">全部（不含回收站）</option>
        <?php foreach ($stages as $key=>$title): ?><option value="<?= $key ?>" <?= $key===$search('stage')?'selected':'' ?>><?= $title ?></option><?php endforeach; ?>
    </select>
    <label>更新于 <input name="from" type="date" value="<?= $search('from') ?>"></label>
    <label>至 <input name="to" type="date" value="<?= $search('to') ?>"></label>
    <button class="primary">查询</button><a href="<?= $this->url($back) ?>">重置</a>
    <a href="?stage=trash">回收站</a>
</form>
<section class="panel docs" data-save="<?= $this->url('/'.$kind.'Save') ?>">
<?= $this->csrfInput() ?>
<?php if (!$results['rows']): ?><p>没有符合条件的<?= $label ?>。</p><?php endif; ?>
<?php foreach ($results['rows'] as $r):
    $id=(int)$r['id']; $state=$r['stage']; $url=$edit.$link(['id'=>$id,'filter_id'=>$filter['id']??'']);
?>
<article data-id="<?= $id ?>" data-revision="<?= (int)$r['revision'] ?>">
    <div><small>#<?= $id ?>　<?= $this->e($navs[$r['nav_id']] ?? '未分类') ?>　<?= $this->formatTime($r['stamp']) ?></small>
    <h2><?= $this->e($r['title'] ?: '未命名草稿') ?></h2></div>
    <span class="badge <?= $state==='live'?'done':'pending' ?>"><?= $stages[$state] ?></span>
    <div class="row-actions">
    <?php if ($state==='trash'): ?>
        <button data-act="restore">恢复为未公开稿</button>
    <?php elseif ($state==='merged'): ?>
        原链接已跳转
    <?php else: ?>
        <a class="button primary" href="<?= $url ?>">编辑</a>
        <button type="button" class="secondary" aria-haspopup="dialog"
            data-preview="<?= $this->e($this->url('/contentPreview?'.http_build_query(['kind'=>$kind,'id'=>$id,'revision'=>(int)$r['revision']]))) ?>"
            data-image="<?= $this->e($r['image'] ?? '') ?>" data-sketch="<?= $this->e($r['sketch'] ?? '') ?>">预览</button>
        <a class="button secondary" href="<?= $url ?>#history">历史</a>
        <?php if (in_array($state,['live','changed'],true)): ?>
        <button data-copy="<?= $this->e($this->contentUrl($editor->path($id))) ?>">复制网址</button>
        <button data-act="offline">下架</button>
        <?php endif; ?>
        <button class="danger" data-act="trash">删除</button>
    <?php endif; ?>
    </div>
</article>
<?php endforeach; ?>
<nav>第 <?= $results['page'] ?> / <?= $results['pages'] ?> 页
<?php for ($n=max(1,$results['page']-3);$n<=min($results['pages'],$results['page']+3);$n++): ?>
<a class="button <?= $results['page']===$n?'primary':'secondary' ?>" href="<?= $link(['page'=>$n]) ?>"><?= $n ?></a>
<?php endfor; ?>
</nav>
</section>
<?php include VIEW_PATH.'admin/studio_modal.php'; ?>
<?php include VIEW_PATH.'admin/flow_controls.php'; ?>
