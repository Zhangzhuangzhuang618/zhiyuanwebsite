<?php
// Minimal DOCX parts for the isolated browser test; no customer files.
$zip = new ZipArchive();
if ($zip->open($argv[1], ZipArchive::CREATE | ZipArchive::EXCL) !== true) exit(1);
if (($argv[2] ?? '') === 'metadata') {
    $zip->addFromString('word/document.xml', <<<'XML'
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>
<w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr><w:r><w:t>广州设备搬迁怎么选</w:t></w:r></w:p>
<w:p><w:pPr><w:pStyle w:val="Subtitle"/></w:pPr><w:r><w:t>资质核验与起重吊装</w:t></w:r></w:p>
<w:p><w:r><w:t>搬迁前，先核对设备清单和进场条件。</w:t></w:r></w:p>
<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>一、确认作业条件</w:t></w:r></w:p>
</w:body></w:document>
XML
    );
    $zip->close();
    exit;
}
$zip->addFromString('word/document.xml', <<<'XML'
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
    xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><w:body>
<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>打包清单</w:t></w:r></w:p>
<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>物品</w:t></w:r></w:p>
<w:p><w:r><w:drawing><a:blip r:embed="i1"/></w:drawing></w:r></w:p>
<w:p><w:pPr><w:pStyle w:val="ListNumber"/></w:pPr><w:r><w:t>第一项</w:t></w:r></w:p>
<w:p><w:pPr><w:pStyle w:val="ListNumber"/></w:pPr><w:r><w:t>第二项</w:t></w:r></w:p>
<w:tbl><w:tr><w:tc><w:p><w:r><w:t>书房</w:t></w:r></w:p></w:tc></w:tr></w:tbl>
<w:p><w:hyperlink r:id="link"><w:r><w:t>说明</w:t></w:r></w:hyperlink></w:p>
<w:p><w:r><w:t>&lt;script&gt;示例代码&lt;/script&gt;</w:t></w:r></w:p>
<w:p><w:r><w:drawing><a:blip r:embed="i2"/></w:drawing><w:drawing><a:blip r:embed="i1"/></w:drawing></w:r></w:p>
</w:body></w:document>
XML
);
$zip->addFromString('word/_rels/document.xml.rels', '<Relationships>
<Relationship Id="link" TargetMode="External" Target="https://example.org/"/>
<Relationship Id="i1" Target="media/first.jpg"/><Relationship Id="i2" Target="media/second.png"/>
</Relationships>');
$zip->addFile(__DIR__.'/../public/static/home/images/icon_line.jpg', 'word/media/first.jpg');
$zip->addFile(__DIR__.'/../public/static/home/images/icon_address.png', 'word/media/second.png');
$zip->close();
