// PLAYWRIGHT_MODULE=/path/to/playwright node tests/AdminCaseEditorTest.cjs
const { chromium, webkit } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const { spawn } = require('node:child_process');
const { mkdtempSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const net = require('node:net');
async function testToolbar(page,context,base){
    const canvas=page.frameLocator('.case-canvas');
    const body=canvas.locator('body[contenteditable=true]');
    const click=label=>page.getByRole('button',{name:label,exact:true}).click();
    const select=async(html,cursor=false)=>body.evaluate((b,[html,c])=>{
      const d=b.ownerDocument;b.focus();b.innerHTML=html;
      const r=d.createRange();r.selectNodeContents(b.firstElementChild);
      if(c)r.collapse(true);
      const s=d.getSelection();s.removeAllRanges();s.addRange(r);
    },[html,cursor]);
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await context.request.post(base+'/test-admin/login',{form:{username:'test',password:'test-password'}});
    // A list preview must not turn a published CRLF article into an edited draft.
    const saves=[];
    page.on('request',r=>{if(/\/(article|case)Save$/.test(r.url()))saves.push(r.method());});
    const previewTable=async text=>{
      await page.goto(base+'/test-admin/articles?id=4');
      const row=page.locator('article[data-id="4"]');
      await row.getByRole('button',{name:'预览',exact:true}).click();
      assert.equal(page.url(),base+'/test-admin/articles?id=4');
      const preview=page.frameLocator('.preview-area iframe');
      await preview.locator('th[scope="col"]').filter({hasText:'路线'}).waitFor();
      await preview.getByText(text,{exact:true}).waitFor();
      await click('手机 375');
      assert.equal(await preview.locator('th[scope="row"]').textContent(),'天河到番禺');
      await click('列表卡片');
      assert.equal(await page.locator('.list-preview h2').textContent(),'路线报价');
      await click('返回列表');
      await page.locator('.preview-area iframe').waitFor({state:'detached'});
      assert.equal(await page.locator('.filters [name=id]').inputValue(),'4');
    };
    await previewTable('测试路线');
    await page.getByRole('link',{name:'编辑',exact:true}).click();
    await page.locator('#stage').filter({hasText:'已发布'}).waitFor();
    assert.doesNotMatch(await page.locator('#stage').textContent(),/有修改/);
    assert.deepEqual(saves,[]);
    await click('整页预览');
    await page.frameLocator('.preview-area iframe').getByText('测试路线',{exact:true}).waitFor();
    await click('返回编辑');
    assert.deepEqual(saves,[]);
    await body.locator('p').evaluate(p=>p.textContent='改稿路线');
    await click('存草稿');
    await page.locator('#update-note').filter({hasText:'草稿已保存'}).waitFor();
    saves.length=0;
    await previewTable('改稿路线');
    assert.match(await (await fetch(base+'/detail/news4.html')).text(),/测试路线/);
    await page.goto(base+'/test-admin/casesManage?id=1');
    await click('预览');
    await page.frameLocator('.preview-area iframe').getByText('原始正文 & 特殊字符',{exact:true}).waitFor();
    await click('关闭');
    assert.equal(page.url(),base+'/test-admin/casesManage?id=1');
    const paged=base+'/test-admin/articles?page=2&stage=live';
    await page.goto(paged);
    const middle=page.locator('.docs button[data-preview]').nth(12);
    await middle.evaluate(b=>b.scrollIntoView({block:'center'}));
    const y=await page.evaluate(()=>window.scrollY);
    assert(y>0);
    await middle.click();
    await page.locator('dialog[open] .preview-area').waitFor();
    await page.keyboard.press('Escape');
    await page.locator('#studio-modal').waitFor({state:'hidden'});
    assert.equal(page.url(),paged);
    assert.equal(await page.evaluate(()=>window.scrollY),y);
    assert.deepEqual(saves,[]);
    await page.goto(base+'/test-admin/articleEdit?id=1');
    const sample='<p>选中这段</p><p>末段不变</p>';
    for(const [label,selector] of [['小标题','h2'],['次级标题','h3'],['引用','blockquote'],['加粗','b,strong'],['斜体','i,em'],['编号列表','ol li'],['项目列表','ul li']]){
      await select(sample);
      await click(label);
      assert.equal(await body.locator(selector).first().textContent(),'选中这段',label);
      assert.equal(await body.evaluate(b=>b.lastElementChild.textContent),'末段不变');
    }
    await select('<h2>改回段落</h2>',true);
    await click('段落');
    assert.equal(await body.locator('p').textContent(),'改回段落');
    for(const [label,align] of [['居中','center'],['右对齐','right'],['左对齐','left']]){
      await click(label);
      assert.equal(await body.locator('p').evaluate(p=>getComputedStyle(p).textAlign),align);
    }
    await select(sample);
    await click('加粗');await click('清除格式');
    assert.equal(await body.locator('b,strong').count(),0);
    await select(sample);
    page.once('dialog',d=>d.accept('/pricing.html'));
    await click('链接');
    assert.equal(await body.locator('a').textContent(),'选中这段');
    await click('撤销');assert.equal(await body.locator('a').count(),0);
    await click('重做');assert.equal(await body.locator('a').getAttribute('href'),'/pricing.html');
    await select(sample,true);
    await click('分隔线');assert.equal(await body.locator('hr:not([id])').count(),1);
    await click('纯文本粘贴');
    if(await page.locator('.plain-dialog').isVisible()){
      await page.locator('.plain-dialog textarea').fill('纯文字');
      await click('插入纯文本');
      assert((await body.textContent()).includes('纯文字'));
    }else{
      assert.equal(await page.locator('[data-action=plain]').getAttribute('aria-pressed'),'true');
      await click('纯文本粘贴');
    }
    const word='<h1 style="font-size:14pt"><b><span style="font-size:14pt"><font face="宋体">排版</font></span></b><b><o:p></o:p></b></h1>'
      +'<p class="MsoNormal" style="mso-list:l0">正文</p><table><tbody><tr><td>表格</td></tr></tbody></table>';
    await select(word,true);
    await body.locator('h2').click();await click('次级标题');
    assert.equal(await body.locator('h1,h2,font').count(),0);
    await click('存草稿');
    await page.locator('#saved').filter({hasText:'已保存'}).waitFor();
    await page.reload();
    assert.equal(await body.locator('h3').textContent(),'排版');
    assert.equal(await body.locator('td').textContent(),'表格');
    await click('整页预览');
    await page.frameLocator('.preview-area iframe').locator('h3').filter({hasText:'排版'}).first().waitFor();
    const filtered=base+'/test-admin/articles?stage=live&page=2';
    await page.goto(filtered);
    await page.getByRole('link',{name:'＋ 新增新闻资讯'}).click();
    await body.waitFor();
    await page.locator('[name=title]').fill('段落排版兼容测试');
    await page.locator('[name=nav_id]').selectOption('11');
    await click('HTML 编辑');
    const source=page.locator('[name=content]');
    const publish=async()=>{
      await click('首次发布');
      await page.locator('#modal-actions input').check();
      await click('确认发布');
    };
    await source.fill('<p style="font-kerning:auto" onclick="bad()">测试段落</p>');
    await publish();
    await page.locator('#update-note').filter({hasText:'发布未通过，草稿已保留'}).waitFor();
    assert.equal(new URL(page.url()).pathname,'/test-admin/articleEdit');
    assert.match(await source.inputValue(),/测试段落/);
    assert.equal(await page.getByText('重试保存').count(),0);
    await source.fill('<p style="font-kerning:auto;text-indent:2em"><strong>测试段落</strong><a href="/pricing.html">报价</a></p>');
    await click('整页预览');
    const paragraph=page.frameLocator('.preview-area iframe').locator('p').filter({hasText:'测试段落'});
    await paragraph.locator('strong').waitFor();
    assert.equal(await paragraph.getAttribute('style'),'text-indent:2em');
    await click('返回编辑');
    const articleId=new URL(page.url()).searchParams.get('id');
    await publish();
    await page.locator('.notice.success').filter({hasText:'新闻资讯 #'+articleId+' 发布成功'}).waitFor();
    assert.equal(page.url(),filtered);
    assert.equal(await page.locator('[name=stage]').inputValue(),'live');
    assert.match(await (await fetch(base+'/detail/news'+articleId+'.html')).text(),/<p style="text-indent:2em"><strong>测试段落<\/strong><a href="\/pricing.html">报价<\/a><\/p>/);
    await page.reload();
    assert.equal(await page.getByText(/发布成功/).count(),0);
    await page.goto(base+'/test-admin/caseEdit?id=1');
    await select(sample);await click('加粗');
    assert.equal(await body.locator('b,strong').textContent(),'选中这段');
    assert.deepEqual(errors,[]);
    console.log('PASS: toolbar selection, links, undo/redo, lists, Word formatting, preview and case editor');
}

(async () => {
  const directory = mkdtempSync(path.join(tmpdir(), 'case-editor-test-'));
  const port = await new Promise(resolve => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => resolve(p)); }); });
  const root = path.resolve(__dirname, '..');
  const server = spawn('php', ['-d', 'upload_max_filesize=2M', '-d', 'post_max_size=8M', '-S', `127.0.0.1:${port}`, '-t', 'public', 'tests/AdminCaseEditorRouter.php'], { cwd: root, env: {...process.env, CASE_EDITOR_TEST_DIR: directory}, stdio:'ignore' });
  let browser;
  try {
    const base = `http://127.0.0.1:${port}`;
    let ready = false;
    for (let i=0;i<50;i++) { try { await fetch(base+'/test-admin/login'); ready=true; break; } catch { await new Promise(r=>setTimeout(r,100)); } }
    assert(ready, 'test server starts');
    const safariEngine=process.argv.includes('--webkit');
    browser = safariEngine ? await webkit.launch({headless:true}) : await chromium.launch({channel:'chrome', headless:true});
    const context = await browser.newContext({viewport:{width:1280,height:1000}});
    const page = await context.newPage();
    page.setDefaultTimeout(6500);
    if(process.argv.includes('--toolbar')){
      await testToolbar(page,context,base);
      return;
    }
    const save=async()=>{
      const posted=page.waitForResponse(r=>r.url().endsWith('/caseSave') && r.request().postData()?.includes('action=save'));
      await page.locator('#save').click();
      const result=await posted; assert.equal(result.status(),200,await result.text());
      await page.locator('#saved').filter({hasText:'已保存'}).waitFor();
    };
    const errors = []; page.on('pageerror',e=>errors.push(e.message));
    let response = await context.request.post(base+'/test-admin/caseImageUpload');
    assert.equal(response.status(),401);
    await page.goto(base+'/test-admin/login');
    await page.locator('[name=username]').fill('test');
    await page.locator('[name=password]').fill('test-password');
    await page.locator('button[type=submit]').click();
    await page.goto(base+'/test-admin/caseEdit?id=1');
    const canvas = page.frameLocator('.case-canvas');
    await canvas.locator('body[contenteditable=true]').waitFor();
    const legacy = await page.locator('[name=content]').inputValue();
    await save();
    await page.goto(base+'/test-admin/caseEdit?id=1');
    await canvas.locator('body[contenteditable=true]').waitFor();
    assert.equal(await page.locator('[name=content]').inputValue(),legacy,'legacy HTML unchanged');
    // Safari regression: live DOM changes without an input/paste notification.
    await canvas.locator('body').evaluate(body => { body.innerHTML = '<p>2024 年12月31日，案例日期</p>'; });
    await page.locator('[data-action=source]').click();
    assert.equal(await page.locator('[name=content]').inputValue(),'<p>2024 年12月31日，案例日期</p>','source mode reads live DOM without input event');
    await page.locator('[data-action=source]').click();
    await canvas.locator('body').evaluate(body => { body.innerHTML = '<p>直接保存的日期：2024 年12月31日</p>'; });
    await save();
    await page.goto(base+'/test-admin/caseEdit?id=1');
    await canvas.locator('body[contenteditable=true]').waitFor();
    assert.equal(await page.locator('[name=content]').inputValue(),'<p>直接保存的日期：2024 年12月31日</p>','submit reads live DOM without input event');
    const csrf = await page.locator('form.edit-form [name=_csrf]').inputValue();
    response = await context.request.post(base+'/test-admin/caseImageUpload',{multipart:{_csrf:'bad'}});
    assert.equal(response.status(),403);
    response = await context.request.post(base+'/test-admin/caseImageUpload',{multipart:{_csrf:csrf,image:{name:'fake.png',mimeType:'image/png',buffer:Buffer.from('not an image')}}});
    assert.equal(response.status(),422);
    await page.locator('[data-action=source]').click();
    await page.locator('[name=content]').fill('<h2>家具防护</h2><p>图片之前的段落</p><p>图片之后的段落</p>');
    await page.locator('[data-action=source]').click();
    await canvas.locator('p').first().evaluate(el=>{
      const d=el.ownerDocument,r=d.createRange();r.selectNodeContents(el);r.collapse(false);const s=d.getSelection();s.removeAllRanges();s.addRange(r);el.focus();
    });
    await page.locator('[data-action=image]').click();
    // Failed upload keeps the text and permits retry without a page reload.
    await page.locator('.case-image-file').setInputFiles({name:'bad.png',mimeType:'image/png',buffer:Buffer.from('invalid')});
    await page.locator('[data-action=upload]').click();
    await page.locator('.case-editor-status.error').waitFor();
    assert((await page.locator('[name=content]').inputValue()).includes('图片之后的段落'));
    await page.locator('.case-image-file').setInputFiles(path.join(root,'public/static/home/images/icon_line.jpg'));
    await page.locator('.case-image-caption').fill('门框搬运 & 家具防护');
    await page.locator('[data-action=upload]').click();
    await canvas.locator('figure img').waitFor();
    const html = await page.locator('[name=content]').inputValue();
    assert(html.indexOf('图片之前')<html.indexOf('<figure'));
    assert(html.indexOf('<figure')<html.indexOf('图片之后'),'image stays at cursor');
    assert.equal(await canvas.locator('figcaption').innerText(),'门框搬运 & 家具防护');
    assert.equal(await canvas.locator('figure img').getAttribute('alt'),'门框搬运 & 家具防护');
    await canvas.locator('figcaption').fill('修改后的图注 <现场> & 说明');
    await page.locator('[data-action=preview]').click();
    assert.equal(await canvas.locator('body').getAttribute('contenteditable'),'false');
    assert((await page.locator('[name=content]').inputValue()).includes('修改后的图注 &lt;现场&gt; &amp; 说明'));
    await page.locator('[data-action=preview]').click();
    // Repeat insertion at another paragraph, including a batch with separate captions.
    await canvas.getByText('图片之后的段落', {exact:true}).evaluate(el=>{
      const d=el.ownerDocument,r=d.createRange();r.selectNodeContents(el);r.collapse(false);const sel=d.getSelection();sel.removeAllRanges();sel.addRange(r);
    });
    await page.locator('[data-action=image]').click();
    const fixture = path.join(root,'public/static/home/images/icon_line.jpg');
    await page.locator('.case-image-file').setInputFiles([fixture, fixture]);
    await page.locator('.case-image-caption').nth(0).fill('第二张图');
    await page.locator('.case-image-caption').nth(1).fill('第三张图');
    let batchRequests = 0;
    await page.route('**/test-admin/caseImageUpload', async route=>{
      batchRequests++;
      if (batchRequests === 2) await route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:'模拟网络失败'})});
      else await route.continue();
    });
    await page.locator('[data-action=upload]').click();
    await page.locator('.case-editor-status.error').waitFor();
    assert.equal(await canvas.locator('figure img').count(),2,'successful images remain after partial failure');
    assert.equal(await page.locator('.case-image-caption').count(),1,'retry queue contains only remaining file');
    await page.unroute('**/test-admin/caseImageUpload');
    await page.locator('[data-action=upload]').click();
    await page.locator('.case-image-panel').waitFor({state:'hidden'});
    assert.equal(await canvas.locator('figure img').count(),3);
    assert.deepEqual(await canvas.locator('figcaption').allTextContents(),['修改后的图注 <现场> & 说明','第二张图','第三张图']);
    const multiHtml = await page.locator('[name=content]').inputValue();
    assert(multiHtml.indexOf('图片之后的段落') < multiHtml.indexOf('第二张图'),'second insertion uses new paragraph');
    // PHP rejects an oversized cover before application validation: keep all edits.
    await page.locator('[name=cover_image]').setInputFiles({name:'large.jpg',mimeType:'image/jpeg',buffer:Buffer.alloc(3*1024*1024)});
    await page.getByText(/图片超过服务器单张上传限制/).waitFor();
    await canvas.locator('figure img').first().waitFor();
    assert.equal(await canvas.locator('figure img').count(),3,'cover failure preserves body images');
    await page.locator('[name=cover_image]').setInputFiles(fixture);
    await page.locator('#cover').waitFor();
    await save();
    await page.goto(base+'/test-admin/caseEdit?id=1');
    await canvas.locator('figure img').first().waitFor();
    assert((await page.locator('[name=image]').inputValue()).startsWith('/content-image/'),'cover saved together with body');
    assert.equal(await canvas.locator('figure img').count(),3);
    assert.equal(await canvas.locator('figcaption').first().innerText(),'修改后的图注 <现场> & 说明');
    const imageUrl=await canvas.locator('figure img').first().getAttribute('src');
    assert.equal((await context.request.get(base+imageUrl)).status(),200);
    await page.setViewportSize({width:390,height:844});
    assert(await canvas.locator('body').evaluate(el=>el.scrollWidth<=el.clientWidth),'mobile article fits');
    if(process.env.CASE_EDITOR_SCREENSHOT) { await page.locator('.case-editor').scrollIntoViewIfNeeded(); await page.screenshot({path:process.env.CASE_EDITOR_SCREENSHOT,fullPage:true}); }
    const publicPage = await context.newPage();
    const anon=await browser.newContext();
    assert.equal((await anon.request.get(base+imageUrl)).status(),404);
    await page.locator('#publish').click();
    page.on('dialog',d=>d.accept());
    await page.locator('#modal-actions input').waitFor();
    while(await page.locator('.asset-review button').count()) {
      const b=page.locator('.asset-review button').first();
      const done=page.waitForResponse(r=>r.url().endsWith('/assets'));
      await b.click();await done;
    }
    page.removeAllListeners('dialog');
    await page.locator('#modal-actions input').check();
    await page.getByText('确认发布',{exact:true}).click();
    await page.locator('.notice.success').filter({hasText:'服务案例 #1 发布成功'}).waitFor();
    assert.equal(page.url(),base+'/test-admin/casesManage');
    assert.equal((await anon.request.get(base+imageUrl)).status(),200);
    await anon.close();
    await publicPage.goto(base+'/detail_cases1.html');
    assert.equal(await publicPage.locator('.case-article-body figcaption').first().innerText(),'修改后的图注 <现场> & 说明');
    assert.equal(await publicPage.locator('.case-article-body figure img').count(),3);
    await publicPage.close();
    // Reopen a saved case and add another image without selecting a new cover.
    await page.locator('article[data-id="1"]').getByText('编辑',{exact:true}).click();
    await canvas.locator('figure img').first().waitFor();
    const savedCover = await page.locator('[name=image]').inputValue();
    await canvas.locator('body').click();
    await canvas.locator('body').press('ControlOrMeta+End');
    await page.locator('[data-action=image]').click();
    await page.locator('.case-image-file').setInputFiles(fixture);
    await page.locator('.case-image-caption').fill('重新编辑后新增图片');
    await page.locator('#publish').click();
    await page.getByText(/图片未就绪/).waitFor();
    assert(page.url().includes('caseEdit?id=1'),'pending image prevents navigation');
    assert.equal(await page.locator('.case-image-caption').inputValue(),'重新编辑后新增图片');
    await page.locator('[data-action=upload]').click();
    await page.locator('.case-image-panel').waitFor({state:'hidden'});
    assert.equal(await canvas.locator('figure img').count(),4);
    await save();
    await page.goto(base+'/test-admin/caseEdit?id=1');
    await canvas.locator('figure img').first().waitFor();
    assert.equal(await canvas.locator('figure img').count(),4,'new image persists on second edit');
    assert.equal(await page.locator('[name=image]').inputValue(),savedCover,'second edit preserves cover');

    // No-caret paste, including a browser that silently declines insertHTML.
    await page.locator('[data-action=source]').click();
    await page.locator('[name=content]').fill('');
    await page.locator('[data-action=source]').click();
    await canvas.locator('body').evaluate(body => {
      const d = body.ownerDocument;
      d.getSelection().removeAllRanges();
      d.execCommand = () => false;
      const clipboardData = new DataTransfer();
      clipboardData.setData('text/plain', '无光标粘贴正文\n第二段 <非HTML>');
      body.dispatchEvent(new ClipboardEvent('paste', {bubbles:true,cancelable:true,clipboardData}));
    });
    assert((await page.locator('[name=content]').inputValue()).includes('无光标粘贴正文'));
    await page.locator('[data-command=bold]').evaluate(button => {
      const clipboardData = new DataTransfer(); clipboardData.setData('text/plain', '工具栏粘贴');
      button.dispatchEvent(new ClipboardEvent('paste', {bubbles:true,cancelable:true,clipboardData}));
    });
    assert((await page.locator('[name=content]').inputValue()).includes('工具栏粘贴'));
    await save();
    await page.goto(base+'/test-admin/caseEdit?id=1');
    await canvas.locator('body[contenteditable=true]').waitFor();
    const pasted = await page.locator('[name=content]').inputValue();
    assert(pasted.includes('无光标粘贴正文') && pasted.includes('工具栏粘贴'));
    await page.locator('[data-action=source]').click();
    await page.locator('[name=content]').fill('<p><br>&nbsp;</p>');
    await save();
    const pending=await (await context.request.get(base+'/test-admin/contentHistory?kind=case&id=1')).json();
    response=await context.request.post(base+'/test-admin/caseSave',{form:{_csrf:csrf,id:'1',revision:pending.record.revision,privacy:'1',action:'publish'}});
    assert.equal(response.status(),422);
    assert.match(await response.text(),/正文为空/);
    assert.match(await (await context.request.get(base+'/detail_cases1.html')).text(),/修改后的图注/);
    assert.equal((await (await context.request.get(base+'/test-admin/contentHistory?kind=case&id=1&version='+pending.history[0].id)).json()).history.content,pasted,'before-clear backup');
    // The preceding rejected publish leaves the draft open in source mode.
    await page.locator('[name=content]').fill('<p>源代码修改</p><img src="x" onerror="parent.document.title=\'UNSAFE\'">');
    await page.locator('[data-action=preview]').click();
    assert.equal(await canvas.locator('p').innerText(),'源代码修改');
    assert.notEqual(await page.title(),'UNSAFE');

    // Changing an inline date must not split the paragraph or edit the summary.
    await page.goto(base+'/test-admin/articleEdit?id=1');
    await canvas.locator('body[contenteditable=true]').waitFor();
    await page.locator('[name=sketch]').fill('摘要不应变化');
    await canvas.locator('body').evaluate(body=>{
      body.innerHTML='<p>2024 年，项目启动。</p>';
      const d=body.ownerDocument,s=d.getSelection(),r=d.createRange();
      r.setStart(body.firstChild.firstChild,6);r.collapse(true);s.removeAllRanges();s.addRange(r);
      const dt=new DataTransfer();dt.setData('text/plain','12月31日');
      body.dispatchEvent(new ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:dt}));
    });
    assert.equal(await canvas.locator('p').count(),1);
    assert.equal(await canvas.locator('p').innerText(),'2024 年12月31日，项目启动。');
    await page.locator('#saved').filter({hasText:'已保存'}).waitFor();
    await page.reload();
    assert.equal(await canvas.locator('p').innerText(),'2024 年12月31日，项目启动。');
    assert.equal(await page.locator('[name=sketch]').inputValue(),'摘要不应变化');
    await page.locator('#view').click();
    const preview=page.frameLocator('.preview-area iframe');
    await preview.getByText('2024 年12月31日，项目启动。',{exact:true}).waitFor();
    await page.getByText('手机 375',{exact:true}).click();
    assert.equal(await preview.locator('body').evaluate(b=>b.ownerDocument.documentElement.clientWidth),375);
    await page.getByText('电脑 1440',{exact:true}).click();
    assert.equal(await preview.locator('body').evaluate(b=>b.ownerDocument.documentElement.clientWidth),1440);
    const previewAddress=await page.locator('.preview-area iframe').getAttribute('src');
    assert.equal((await fetch(base+previewAddress)).status,401);
    assert.match(await (await fetch(base+'/detail/news1.html')).text(),/测试原文/);
    await page.getByText('返回编辑',{exact:true}).click();
    await page.setViewportSize({width:1440,height:1050});
    if(process.env.CASE_EDITOR_SCREENSHOT) await page.screenshot({path:process.env.CASE_EDITOR_SCREENSHOT+'.desktop.png',fullPage:true});
    const other=await context.newPage();
    await other.goto(base+'/test-admin/articleEdit?id=1');
    await page.locator('[name=title]').fill('测试修改');
    await page.locator('#save').click();
    await page.locator('#update-note').filter({hasText:'草稿已保存'}).waitFor();
    await other.locator('[name=title]').fill('另一个窗口');
    await other.locator('#save').click();
    await other.getByText('对比服务器版本').waitFor({timeout:5000});
    assert.equal(await other.locator('[name=title]').inputValue(),'另一个窗口');
    await other.close();

    // Save even if an editable DOM mutation fires no input/paste event (Safari regression).
    await page.goto(base+'/test-admin/caseEdit');
    await page.locator('[name=title]').fill('临时图文验收');
    await page.locator('[name=nav_id]').selectOption('9');
    await save();
    const newID=new URL(page.url()).searchParams.get('id');
    const newPath=base+'/detail_cases'+newID+'.html';
    assert.equal((await fetch(newPath)).status,404);
    const auto=page.waitForResponse(r=>r.url().endsWith('/caseSave'));
    await canvas.locator('body').evaluate(el=>el.innerHTML='<p>没有 input 事件</p>');
    assert.equal((await auto).status(),200);
    await page.reload();
    await canvas.getByText('没有 input 事件').waitFor();
    await page.locator('[data-action=image]').click();
    await page.locator('.case-image-file').setInputFiles([fixture,fixture,fixture]);
    for(let i=0;i<3;i++)await page.locator('.case-image-caption').nth(i).fill('配图'+i);
    let tries=0;
    await page.route('**/test-admin/caseImageUpload',route=>++tries===2
        ?route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:'离线'})}):route.continue());
    await page.locator('[data-action=upload]').click();
    await page.locator('.case-editor-status.error').waitFor();
    assert.deepEqual(await canvas.locator('figcaption').allTextContents(),['配图0','配图2']);
    await page.locator('[data-action=upload]').click();
    await page.locator('.case-image-panel').waitFor({state:'hidden'});
    assert.deepEqual(await canvas.locator('figcaption').allTextContents(),['配图0','配图1','配图2']);
    await page.unroute('**/test-admin/caseImageUpload');
    await page.locator('#choose').click();
    await page.locator('#modal-body img').first().click();
    await page.route('**/test-admin/caseSave',route=>route.abort());
    await page.locator('[name=title]').fill('断线保留测试');
    await page.locator('#save').click();
    await page.getByText('重试保存').waitFor();
    assert.equal(await page.locator('[name=title]').inputValue(),'断线保留测试');
    await page.unroute('**/test-admin/caseSave');
    await page.getByText('重试保存').click();
    await page.locator('#saved').filter({hasText:'已保存'}).waitFor();
    await page.reload();
    assert.equal(await page.locator('[name=title]').inputValue(),'断线保留测试');
    const privateImage=await page.locator('[name=image]').inputValue();
    assert.equal((await fetch(base+privateImage)).status,404);
    await page.locator('#publish').click();
    page.on('dialog',d=>d.accept());
    await page.locator('#modal-actions input').waitFor();
    while(await page.locator('.asset-review button').count()) {
      const b=page.locator('.asset-review button').first();
      const done=page.waitForResponse(r=>r.url().endsWith('/assets'));
      await b.click();await done;
    }
    page.removeAllListeners('dialog');
    await page.locator('#modal-actions input').check();
    await page.getByText('确认发布',{exact:true}).click();
    await page.locator('.notice.success').filter({hasText:'服务案例 #'+newID+' 发布成功'}).waitFor();
    assert.equal(page.url(),base+'/test-admin/casesManage');
    assert.equal((await fetch(base+privateImage)).status,200);
    assert.match(await (await fetch(newPath)).text(),/断线保留测试/);
    assert((await (await fetch(base+'/sitemap.xml')).text()).includes('/detail_cases'+newID+'.html'));
    const redirect=await fetch(base+'/detail/news2.html?check=1',{redirect:'manual'});
    assert.equal(redirect.status,301);
    assert.equal(redirect.headers.get('location'),'/detail/news3.html?check=1');

    await page.goto(base+'/test-admin/casesManage?q='+encodeURIComponent('断线保留测试'));
    for(const action of ['offline','trash','restore']){
        if(action==='restore')await page.goto(base+'/test-admin/casesManage?stage=trash');
        const selected=page.locator('article[data-id="'+newID+'"]');
        page.once('dialog',d=>d.accept());
        await Promise.all([page.waitForEvent('load'),selected.locator('[data-act='+action+']').click()]);
        assert.equal((await fetch(newPath)).status,404);
        assert.equal((await fetch(base+privateImage)).status,404);
        assert(!(await (await fetch(base+'/sitemap.xml')).text()).includes('/detail_cases'+newID+'.html'));
    }
    await page.goto(base+'/test-admin/articles?page=6');
    await page.locator('.docs article a').first().click();
    await page.getByText('返回列表',{exact:false}).click();
    assert.equal(new URL(page.url()).searchParams.get('page'),'6');
    assert.equal(errors.length,0,errors.join('\n'));
    console.log('PASS: login/CSRF, invalid image rejection, failed-upload recovery, repeated/batch cursor insertion, partial-failure retry, captions, preview, persistence, legacy HTML, mobile layout, sandbox, per-document revisions, real previews, interrupted upload, network retry, recycle, pagination');
  } finally {
    if(browser) await browser.close();
    server.kill();
    await new Promise(resolve=>server.once('exit',resolve));
    rmSync(directory,{recursive:true,force:true});
  }
})().catch(e=>{console.error(e);process.exitCode=1;});
