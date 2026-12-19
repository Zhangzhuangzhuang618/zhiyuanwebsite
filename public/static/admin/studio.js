(() => {
    'use strict';
    const $ = s => document.querySelector(s);
    const make = (tag, text) => {
        const node = document.createElement(tag);
        if (text != null) node.textContent = text;
        return node;
    };
    const button = (text, fn, style='secondary') => {
        const b = make('button', text);
        b.type = 'button'; b.className = style; b.onclick = fn;
        return b;
    };
    async function request(url, body) {
        const options = body ? {method:'POST',body} : {};
        const res = await fetch(url, {...options,cache:'no-store',credentials:'same-origin'});
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !Object.keys(data).length) {
            const error = new Error(data.error || '服务暂时不可用，请稍后重试。');
            error.status = res.status;
            error.current = data.current;
            throw error;
        }
        return data;
    }
    const list = $('.docs');
    const modal = $('#studio-modal'), body = $('#modal-body'), actions = $('#modal-actions');
    function open(title) {
        body.replaceChildren();actions.replaceChildren();
        $('#modal-title').textContent = title;
        modal.classList.remove('wide');
        if (!modal.open) modal.showModal();
    }
    const close = () => modal.close();
    $('#close-modal').onclick = close;
    modal.addEventListener('close',()=>{if (!modal.open) body.replaceChildren();});
    function showPreview(url,fields) {
        open(list ? '内容预览' : '草稿预览');modal.classList.add('wide');
        const frame=make('iframe');frame.title='官网整页预览';
        frame.setAttribute('sandbox','allow-same-origin');
        const area=make('div');area.className='preview-area';area.append(frame);
        const card=make('article');card.className='list-preview';card.hidden=true;
        if (/^\/(static|content-image|upload)\//.test(fields.image)) {
            const img=make('img');img.src=fields.image;card.append(img);
        }
        card.append(make('h2',fields.title),make('p',fields.sketch));
        body.append(area,card);
        const show=width=>{
            area.hidden=!width;card.hidden=!!width;
            if(!width)return;
            frame.style.width=width+'px';
            const zoom=Math.min(1,area.clientWidth/width);
            frame.style.transform='scale('+zoom+')';
            frame.style.height=(area.clientHeight/zoom)+'px';
        };
        actions.append(button('电脑 1440',()=>show(1440)),button('手机 375',()=>show(375)),button('列表卡片',()=>show(0)),button(list ? '返回列表' : '返回编辑',close,'primary'));
        frame.src=url;
        show(1440);
    }
    if (list) {
        list.addEventListener('click', async e => {
            const b = e.target.closest('button');
            if (!b) return;
            if (b.dataset.copy) {
                try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = '已复制'; }
                catch { prompt('复制公开网址', b.dataset.copy); }
                return;
            }
            const row = b.closest('article');
            if (b.dataset.preview) {
                showPreview(b.dataset.preview, {
                    title:row.querySelector('h2').textContent,
                    image:b.dataset.image, sketch:b.dataset.sketch
                });
                return;
            }
            if (!b.dataset.act) return;
            const message = {offline:'下架后访客将无法查看，保留草稿和发布历史。',trash:'移入回收站后访客将无法查看，可在回收站恢复。',restore:'恢复为未公开稿件，不会自动上线。'};
            if (!confirm(row.querySelector('h2').textContent + '\n' + message[b.dataset.act] + '确认继续？')) return;
            b.disabled = true;
            try {
                await request(list.dataset.save,new URLSearchParams({...row.dataset,action:b.dataset.act,confirm:1,_csrf:list.querySelector('input').value}));
                location.reload();
            } catch(err) { alert(err.message); b.disabled = false; }
        });
        return;
    }
    const form = $('form.studio');
    if (!form) return;
    const {base,kind} = form.dataset;
    let record = JSON.parse(form.dataset.record);
    const labels = {share_image:'分享图',title:'标题',nav_id:'栏目',sort:'排序',sketch:'摘要',image:'封面',content:'正文与配图',seo_title:'搜索标题',seo_keyword:'关键词',seo_content:'搜索描述'};
    const field = name => form.elements.namedItem(name);
    const status = $('#saved'), note = $('#update-note');
    const stage = {draft:'草稿', live:'已发布', changed:'已发布，有修改', offline:'已下架'};
    const date = value => value ? new Date(value*1000).toLocaleString('zh-CN',{hour12:false}) : '';
    let idle, maxWait, saving, conflict, locked=false, coverPending=false, changed=false, stamp=0;
    const editor = $('.case-editor');
    function notice(text, error=false) {
        note.hidden = !text; note.className = error ? 'error' : 'success';
        note.replaceChildren(document.createTextNode(text));
    }
    function values() {
        editor.sync?.();
        return Object.fromEntries(Object.keys(labels).map(k=>[k,field(k).value]));
    }
    const pending = () => coverPending || !!editor.pending?.();
    function cover() {
        const src = field('image').value;
        const pic = $('#cover');
        pic.hidden = !/^(?:https:\/\/(?:www\.)?zhiyuanbj\.cn)?\/(upload|static|content-image)\//i.test(src);
        if (pic.hidden) pic.removeAttribute('src');
        else if (pic.getAttribute('src') !== src) pic.src=src;
    }
    function checks() {
        const t = make('template');
        t.innerHTML = editor.content?.() ?? field('content').value;
        const imgs = [...t.content.querySelectorAll('img')];
        const text = t.content.textContent.replace(/[\s\u200b\ufeff]/g,'');
        $('#counts').textContent = text.length + ' 字　' + imgs.length + ' 张配图';
        const problems = [];
        if (!field('title').value.trim()) problems.push(['title','请填写标题']);
        if (!Number(field('nav_id').value)) problems.push(['nav_id','请选择栏目']);
        if (!text && !(kind==='case' && imgs.length)) problems.push(['content','请填写有效正文']);
        if (pending()) problems.push(['content','图片未就绪，完成上传或移除后再发布']);
        const box = $('#checks'); box.replaceChildren();
        for (const [key,message] of problems) box.append(button(message,()=> {
            const target = key==='content' && field(key).hidden ? $('.case-canvas') : field(key);
            target.scrollIntoView({block:'center'}); target.focus();
        },'danger'));
        if (!problems.length) box.append(make('div','✓ 标题、栏目和正文已填写'));
        const missing = [];
        if (!field('image').value) missing.push('封面');
        if (!field('sketch').value.trim()) missing.push('摘要');
        if (imgs.some(i=>!i.alt)) missing.push('替代文字');
        if (imgs.some(i=>!i.closest('figure')?.querySelector('figcaption')?.textContent.trim())) missing.push('图注');
        if (imgs.some(i=>/^(?:\/ueditor\/|https?:\/\/)/i.test(i.getAttribute('src')||'')))
            box.append(make('p','含旧图或完整网址，请核对原图。新增外部图片请改为本地上传。'));
        if (missing.length) box.append(make('small','建议补充：'+missing.join('、')));
        return problems;
    }
    function paint() {
        $('#doc-id').textContent = record.id ? '#'+record.id : '新建';
        $('#stage').textContent = stage[record.state] + (record.published ? '　首发 '+date(record.published) : '');
        status.textContent = changed ? '尚未保存' : record.saved ? '已保存 '+date(record.saved) : '';
        $('#publish').textContent = record.published ? '发布修改' : '首次发布';
        $('#live').hidden = !record.live; $('#live').href=record.url;
        $('#discard').hidden=record.state!=='changed';
        $('#compare').disabled=!record.live;
        cover();checks();editor.dispatchEvent(new Event('refresh-snippet'));
    }
    function diff(a,b) {
        const before = a || {};
        let count = 0;
        for (const [key,label] of Object.entries(labels)) {
            if (String(before[key]??'') === String(b[key]??'')) continue;
            count++;
            const section=make('section');section.className='compare';
            const format = v=>key==='nav_id' ? [...field(key).options].find(o=>o.value==v)?.textContent || v : v;
            section.append(make('b', label));
            if (a) section.append(make('del', format(a[key])||'空'));
            section.append(make('ins', format(b[key])||'空'));body.append(section);
        }
        if (!count) body.append(make('p','内容一致。'));
    }
    function failed(err) {
        if (modal.open) close();
        notice(err.message || '连接中断，请检查网络后重试。',true);
        if (err.status===409 && err.current) {
            conflict=err.current;
            status.textContent='版本冲突，未覆盖';
            note.append(button('对比服务器版本',()=> {open('服务器版本 / 当前输入');diff(conflict.fields,values());}),
                button('复制本地内容',async()=>{
                    const text=Object.entries(values()).map(([k,v])=>labels[k]+'：'+v).join('\n');
                    try { await navigator.clipboard.writeText(text); }
                    catch {open('复制本地内容');const area=make('textarea');area.rows=15;area.value=text;body.append(area);area.select();}
                }),button('重新载入',()=>{if(confirm('请先复制修改，重新载入会放弃当前页面上的未保存输入。')){changed=false;window.onbeforeunload=null;location.reload();}}));
            return;
        }
        if (err.status===401 || err.status===403) {
            const a=make('a','新窗口登录');a.href=base+'/login';a.target='_blank';a.rel='noopener';note.append('　',a);
        }
        if (changed) status.textContent='保存未确认';
        note.append(button('重试保存',async()=>{
            try { field('_csrf').value=(await request(base+'/editorSession')).csrf; await save(true); }
            catch(error){failed(error);}
        }));
        note.scrollIntoView({block:'nearest'});
    }
    function schedule() {
        stamp++; changed=true;
        if (!conflict) {
            status.textContent='尚未保存';
            clearTimeout(idle);
            idle=setTimeout(()=>save().catch(failed),3000);
            if (!maxWait) maxWait=setTimeout(()=>save().catch(failed),30000);
        }
        checks();
    }
    function clearTimers() {
        clearTimeout(idle);clearTimeout(maxWait);maxWait=null;
    }
    const post = (action,data={}) => request(form.action,new URLSearchParams({
        action,revision:record.revision,id:record.id,_csrf:field('_csrf').value,...data
    }));
    async function save(force=false) {
        if (locked || conflict) throw new Error('请先处理版本冲突或等待当前操作完成。');
        while (saving) await saving;
        const fields=values();
        // Textareas use LF even when the saved article uses CRLF.
        const untouched=Object.keys(labels).every(k=>String(record.fields[k]).replace(/\r\n?/g,'\n')===fields[k]);
        if (!changed && !force && record.id && untouched && !pending()) return;
        clearTimers();
        const serial=stamp;
        changed=true;
        status.textContent='正在保存…';
        saving=post('save',{...fields,pending:pending()?1:0}).then(result=>{
            record=result;
            const url=new URL(location.href);url.searchParams.set('id',record.id);
            history.replaceState(null,'',url);
            changed=serial!==stamp;
            if(!changed && fields.content!==record.fields.content){
                field('content').value=record.fields.content;editor.reload?.();
                notice('已同步当前公共资料，请再次核对。');
            }
            paint();
            if (!changed && !record.saved)status.textContent='已保存（无修改）';
            if (!changed) notice(record.pending?'已保存文字，仍有待处理图片。':'');
        }).finally(()=>{saving=null;});
        await saving;
    }

    form.saveWork=async()=>{
        try {await save();}catch(e){failed(e);throw e;}
        if(changed || pending())throw new Error('请先完成保存及配图。');
        return record;
    };
    form.addEventListener('input',e=>{
        if (!labels[e.target.name]) return;
        if (e.target.name==='image') cover();
        schedule();
    });
    editor.addEventListener('body-change',schedule);
    form.addEventListener('submit',e=>{
        e.preventDefault();
        save(true).then(()=>{if(!changed)notice(pending()?'已保存文字，图片仍未处理完成。':'草稿已保存，公开版未变。');}).catch(failed);
    });
    window.onbeforeunload=e=>{if(changed||pending()||saving||locked){e.preventDefault();e.returnValue='';}};
    $('#compare').onclick=()=>{open('线上版 / 当前修改');diff(record.live,values());};
    function loadFields() {
        for (const key in labels) field(key).value = record.fields[key];
        editor.reload?.();paint();
    }
    async function change(action,params={}) {
        if (locked || conflict || pending() || changed || saving) {
            failed(new Error('请等待保存或上传完成后再确认。'));return;
        }
        locked=true;
        clearTimers();
        form.inert=true;
        try {
            record=await post(action,{...params,confirm:1});
            if (action==='publish') {
                window.onbeforeunload=null;
                location.replace($('#back-to-list').href);
                return;
            }
            changed=false;close();loadFields();
            notice('已恢复为工作稿，公开版未变。'+(record.notice||''));
            if ($('#versions').open) await historyList();
        } catch(err) {
            if (action==='publish' && err.status===422) {
                close();
                notice('发布未通过，草稿已保留。'+err.message,true);
                note.scrollIntoView({block:'nearest'});
            } else failed(err);
        }
        finally {locked=false;form.inert=false;}
    }
    $('#discard').onclick=async()=>{
        if (pending() || !confirm('放弃本次改稿？当前内容会备份到历史版本。')) return;
        try {await save();await change('discard');} catch(e){failed(e);}
    };
    $('#review-first').onclick=async()=>{
        try {
            await save();if (changed)throw new Error('请保存后重新检查。');
            open('内容检查与内链建议');await editor.review(record,null);
        } catch(e){failed(e);}
    };
    $('#publish').onclick=async()=>{
        try {
            await save();
            if (changed) throw new Error('稿件又有修改，请重新检查。');
            if (checks().length) {$('#checks').closest('details').open=true;$('#checks button').click();return;}
            if (record.state==='live') {notice('内容与线上版一致，无需再次发布。');return;}
            open('确认发布到志远搬家官网');
            body.append(make('h3',record.fields.title),make('p',field('nav_id').selectedOptions[0].text+'　'+record.url));
            diff(record.live,record.fields);
            await editor.review(record,reason=>change('publish',{privacy:1,reason}));
        } catch(e){failed(e);}
    };
    const infoUrl=()=>base+'/contentHistory?kind='+kind+'&id='+record.id;
    async function historyList(){
        const box=$('#history');box.replaceChildren();
        if (!record.id) {box.textContent='暂无历史记录';return;}
        const result=await request(infoUrl());
        if (!result.history.length) box.textContent='首次修改前将自动备份原稿。';
        for (const h of result.history) {
            const row=make('div');row.append(make('b',h.event+' · V'+h.revision),make('small',date(h.created)+'　'+h.actor));
            if(h.reason)row.append(make('p','保留原因：'+h.reason));
            row.append(button('查看差异',async()=>{
                try {
                    const {history:version}=await request(infoUrl()+'&version='+h.id);
                    open('当前稿 / '+h.event+' V'+h.revision);
                    diff(values(),version);
                    actions.append(button('恢复为草稿',async()=>{
                        if (pending()) {alert('请先处理待上传图片。');return;}
                        if (!confirm('将当前修改备份，恢复为工作稿，不改变线上版本。继续吗？')) return;
                        try {await save();await change('recover',{version:h.id});} catch(e){failed(e);}
                    },'primary'));
                } catch(e){failed(e);}
            }));box.append(row);
        }
    }
    $('#versions').ontoggle=()=>{if($('#versions').open)historyList().catch(failed);};
    async function preview(savedOnly=false) {
        try {
            // Older bookmarks with #preview still open the saved revision.
            if (!savedOnly) await save();
            if(changed) throw new Error('有更新的输入，请再次预览。');
            showPreview(base+'/contentPreview?kind='+kind+'&id='+record.id+'&revision='+record.revision,record.fields);
        } catch(e){failed(e);}
    }
    $('#view').onclick=()=>preview();
    function setCover(src) {
        field('image').value=src;coverPending=false;field('cover_image').value='';
        cover();editor.dispatchEvent(new Event('refresh-snippet'));schedule();
    }
    $('#remove-cover').onclick=()=>setCover('');
    $('#choose').onclick=()=>{
        const t=make('template');t.innerHTML=editor.content?.() ?? values().content;
        open('选择正文图片作为封面');
        for(const img of t.content.querySelectorAll('img')){
            const url=img.getAttribute('src')||'';
            if(!/^(?:https:\/\/(?:www\.)?zhiyuanbj\.cn)?\/(upload|static|content-image)\//i.test(url)) continue;
            const b=button('',()=>{setCover(url);close();});
            const thumb=make('img');thumb.src=url;thumb.alt=img.alt||'选择此图';
            b.append(thumb);body.append(b);
        }
        if (!body.childElementCount) body.textContent='正文中暂无可用图片。';
    };
    field('cover_image').onchange=async e=>{
        const file=e.target.files[0];if (!file)return;
        const input=e.target;input.disabled=true;coverPending=true;schedule();
        $('#remove-cover').disabled=$('#choose').disabled=true;
        const data=new FormData();data.append('_csrf',field('_csrf').value);data.append('image',file);
        try { const result=await request(editor.dataset.uploadUrl,data);setCover(result.url); }
        catch(err){input.value='';failed(err);}
        finally{input.disabled=false;$('#remove-cover').disabled=$('#choose').disabled=false;}
    };
    if(record.pending) {
        coverPending=true;
        notice('上次有待处理图片。请重新选择文件，或确认移除未上传项。',true);
        note.append(button('移除未上传项',()=>{coverPending=false;schedule();notice('');}));
    }
    paint();
    if(record.id && location.hash==='#preview') preview(true);
    if(location.hash==='#history') $('#versions').open=true;
})();
