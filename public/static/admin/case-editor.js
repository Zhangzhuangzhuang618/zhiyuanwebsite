(() => {
    'use strict';
    const root=document.querySelector('.case-editor');
    if (!root) return;
    const $=selector=>root.querySelector(selector);
    const form=root.closest('form'), frame=$('.case-canvas'), source=$('.case-source');
    const panel=$('.case-image-panel'), files=$('.case-image-file'), properties=$('.selected-image');
    const status=$('.case-editor-status');
    let doc,range,mode='visual',baseline,plain=false,queue=[],busy=false,image=null,replace=null;
    let sandboxEvents=false,importing=false;
    const esc=text=>text.replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const notify=()=>root.dispatchEvent(new Event('body-change'));
    function message(text,error=false) {status.textContent=text;status.classList.toggle('error',error);}
    function bodyHTML(){
        // Keep the native undo anchors in the live canvas only, never in draft HTML.
        if(!doc.body.querySelector(':scope > [data-word-anchor]'))return doc.body.innerHTML;
        const copy=doc.body.cloneNode(true);
        for(const anchor of copy.querySelectorAll(':scope > [data-word-anchor]')){
            if(anchor.innerHTML==='<br>')anchor.remove();
            else anchor.replaceWith(...anchor.childNodes);
        }
        return copy.innerHTML;
    }
    function sync() {
        if(!doc || mode==='source' || !doc.body || importing) return;
        // Safari can mutate the DOM without dispatching an input event. Preserve untouched raw HTML.
        const html=bodyHTML();
        if(html!==baseline){source.value=html;baseline=html;notify();}
    }
    function remember(){
        if(!doc || busy || mode!=='visual') return;
        const s=doc.getSelection();
        if(s.rangeCount && doc.body.contains(s.anchorNode) && doc.body.contains(s.focusNode)) {
            range=s.getRangeAt(0).cloneRange();
        }
    }
    function sameSelection(s){
        if(!range || !s.rangeCount)return false;
        const live=s.getRangeAt(0);
        return live.startContainer===range.startContainer && live.startOffset===range.startOffset &&
            live.endContainer===range.endContainer && live.endOffset===range.endOffset;
    }
    function restore(useLive=true){
        // WebKit may suppress selectionchange in the script-disabled iframe.
        // Read the actual selection before changing focus, not just the last cached range.
        if(useLive && !busy && doc.hasFocus()) remember();
        if(!doc.hasFocus())doc.body.focus({preventScroll:true});
        if(!range || !doc.body.contains(range.startContainer)){
            range=doc.createRange();range.selectNodeContents(doc.body);range.collapse(false);
        }
        const s=doc.getSelection();
        if(sameSelection(s))return;
        s.removeAllRanges();s.addRange(range);
    }
    // WebKit can paste Office HTML natively without sending paste to the parent.
    // Keep the nodes (including tables, links and images), not Word's typography.
    function cleanOffice(nodes){
        const elements=nodes.filter(n=>n.nodeType===1 && doc.body.contains(n));
        const office='o\\:p, [class^="Mso"], [style*="mso-"]';
        if(!elements.some(n=>n.matches(office)||n.querySelector(office)))return;
        for(const el of elements.flatMap(n=>[n,...n.querySelectorAll('*')]).reverse()){
            if(el.hasAttribute('style')){
                const align=el.style.textAlign;
                el.removeAttribute('style');
                if(['left','center','right'].includes(align))el.style.textAlign=align;
            }
            if(el.matches('[class^="Mso"]'))el.removeAttribute('class');
            if(el.matches('o\\:p,font,span:not([class])'))el.replaceWith(...el.childNodes);
            else if(el.matches('b:empty,i:empty'))el.remove();
            else if(el.localName==='h1'){
                const h=doc.createElement('h2');h.append(...el.childNodes);el.replaceWith(h);
            }
        }
    }
    function reload(){
        if(!doc) return;
        let html=source.value;
        if(!html.includes('<') && /&lt;[a-z][a-z0-9]*(?:\s|&gt;)/i.test(html)){
            const t=document.createElement('textarea');t.innerHTML=html;html=t.value;
        }
        doc.body.innerHTML=html;
        if(mode==='visual' && !JSON.parse(form.dataset.record).published){
            cleanOffice([...doc.body.children].filter(n=>n.matches('h1,h2,h3,p,ul,ol,li')));
        }
        baseline=doc.body.innerHTML;
        range=null;properties.hidden=true;image=null;
    }
    root.content=()=>mode==='source'||!doc?.body ? source.value : bodyHTML();
    root.sync=sync;root.reload=reload;
    root.pending=()=>busy||queue.length>0;
    function insert(html) {
        restore();
        const before=doc.body.innerHTML;
        const inserted=doc.execCommand('insertHTML',false,html);
        if(!inserted && doc.body.innerHTML===before) {
            const fragment=range.createContextualFragment(html),last=fragment.lastChild;
            if(!last)throw new Error('未插入内容，请点击正文后重试。');
            range.deleteContents();range.insertNode(fragment);range.setStartAfter(last);range.collapse(true);restore(false);
        }
        if(doc.body.innerHTML===before) throw new Error('正文没有变化，请检查光标位置。');
        sync();const selection=doc.getSelection();
        if(selection.rangeCount)range=selection.getRangeAt(0).cloneRange();
    }
    function visual(){
        if(mode!=='visual'||busy||!doc)throw new Error('请返回可视化编辑模式，等待上传完成。');
    }
    root.insert=html=>{visual();insert(html);};
    root.requireVisual=visual;
    // Sandboxed WebKit groups a scripted insertion with adjacent typing.
    // End the group on both sides of the import, checking the round trip before saving.
    function splitTyping(){
        if(sandboxEvents || !doc.queryCommandEnabled('undo'))return;
        const current=doc.body.innerHTML;
        if(doc.execCommand('undo'))doc.execCommand('redo');
        if(doc.body.innerHTML!==current)throw new Error('浏览器无法独立撤销导入，已保留原稿。');
    }
    root.appendWord=(html,count)=>{
        visual();
        // A body-end caret can land inside the last list item or table cell.
        // Insert into a fresh block as one undoable edit, never via direct DOM fallback.
        const anchor=doc.createElement('div');
        anchor.dataset.wordAnchor='';
        anchor.append(doc.createElement('br'));
        const original=doc.body.innerHTML;
        doc.body.focus({preventScroll:true});
        importing=true;
        try{
            splitTyping();
            doc.body.append(anchor);
            doc.getSelection().collapse(anchor,0);
            doc.execCommand('insertHTML',false,html);
            if(!anchor.firstChild || anchor.innerHTML==='<br>')throw new Error('浏览器未插入 Word 正文，请重试。');
            splitTyping();
        }catch(error){
            anchor.remove();
            if(doc.body.innerHTML!==original)doc.body.innerHTML=original;
            throw error;
        }finally{
            importing=false;
        }
        remember();selectImage(null);sync();
        message('Word 已追加至正文末尾。'+(count?'请在素材库核准新图片后再发布。':''));
    };
    root.outline=html=>{
        visual();
        const section=doc.body.querySelector('.case-outline');
        if(section)section.outerHTML=html;
        else doc.body.insertAdjacentHTML('afterbegin',html);
        range=null;sync();
    };
    root.format=type=>{
        visual();restore();
        if(type==='indent'){
            const block=()=>doc.getSelection().anchorNode?.parentElement?.closest('p,h2,h3,li,blockquote,div');
            if(!block())doc.execCommand('formatBlock',false,'p');
            block()?.classList.toggle('editor-indent');
        } else {
            if(range.collapsed)throw new Error('请先在正文中选中要强调的文字。');
            const span=doc.createElement('span');span.className='editor-'+type;
            try{range.surroundContents(span);}catch{throw new Error('请在同一段内选择连续的文字。');}
        }
        sync();
    };
    function cleanPaste(html) {
        const t=document.createElement('template');t.innerHTML=html;
        t.content.querySelectorAll('script,style,iframe,object,embed,noscript,meta,link,svg').forEach(n=>n.remove());
        const convert=node=>{
            if(node.nodeType===3)return esc(node.textContent);
            if(node.nodeType!==1)return '';
            let tag=node.localName;
            const children=Array.from(node.childNodes,convert).join('');
            if(tag==='br'||tag==='hr')return '<'+tag+'>';
            if(tag==='a' && /^(https?:\/\/|\/(?!\/)|#)/i.test(node.getAttribute('href')||''))return '<a href="'+esc(node.getAttribute('href'))+'">'+children+'</a>';
            if(tag==='h1')tag='h2';
            if(tag==='div')tag='p';
            if(/^h[456]$/.test(tag))tag='h3';
            if(tag==='span' && /^(bold|[6-9]00)$/.test(node.style.fontWeight))tag='strong';
            if(!['p','h2','h3','ol','ul','li','strong','b','em','i','blockquote','u'].includes(tag))return children;
            return '<'+tag+'>'+children+'</'+tag+'>';
        };
        return Array.from(t.content.childNodes,convert).join('').trim();
    }
    function textHTML(text){
        const lines=text.split(/\r?\n/);
        return lines.length===1 ? esc(text) : lines.map(l=>'<p>'+(esc(l)||'<br>')+'</p>').join('');
    }
    function paste(e) {
        if(!doc||mode!=='visual'||busy)return;
        const data=e.clipboardData;
        e.preventDefault();remember();
        if(data.files.length) {selectFiles(data.files);return;}
        const text=data.getData('text/plain');
        let html=plain?'':cleanPaste(data.getData('text/html'));
        if(!html && text)html=textHTML(text);
        if(!html) {message('没有可插入的文字或图片。',true);return;}
        try {insert(html);message('已粘贴，请核对正文。');}
        catch(err){message(err.message,true);}
    }
    document.addEventListener('paste',e=>{
        if((e.target===document.body || root.contains(e.target)) && !e.target.closest('input,textarea,select,[contenteditable]'))paste(e);
    });
    function controls() {
        root.querySelectorAll('.case-toolbar button').forEach(b=>{
            b.disabled=busy || (mode!=='visual' && !['full','source','preview'].includes(b.dataset.action));
        });
        for(const value of ['source','preview']) $('[data-action='+value+']').setAttribute('aria-pressed',String(mode===value));
    }
    function switchMode(next) {
        sync();
        if(mode==='source') {
            const t=document.createElement('template');t.innerHTML=source.value;
            if(next==='visual' && (t.innerHTML!==source.value || /&lt;(?:p|div|img|h[1-6])(?:\s|&gt;)/i.test(source.value)) &&
                !confirm('切换后再改正文，浏览器可能调整以下 HTML。继续？\n原文：'+source.value.slice(0,180)+'\n转换后：'+t.innerHTML.slice(0,180)))return;
            reload();
        }
        mode=next;
        properties.hidden=true;
        source.hidden=mode!=='source';frame.hidden=mode==='source';
        doc.body.contentEditable=String(mode==='visual');
        controls();
    }
    function selectImage(img) {
        image=img;properties.hidden=!image;
        if (!image) return;
        $('.image-alt').value=image.alt;
        $('.image-caption').value=image.closest('figure')?.querySelector('figcaption')?.textContent||'';
    }
    function figure() {
        if(image.closest('figure'))return image.closest('figure');
        const f=doc.createElement('figure');image.replaceWith(f);f.append(image);
        return f;
    }
    $('.image-alt').oninput=e=>{image.alt=e.target.value;sync();};
    $('.image-caption').oninput=e=>{
        const f=figure();let caption=f.querySelector('figcaption');
        if(!caption){caption=doc.createElement('figcaption');f.append(caption);}
        caption.textContent=e.target.value;sync();
    };
    frame.addEventListener('load',()=>{
        doc=frame.contentDocument;reload();
        doc.body.contentEditable='true';
        doc.body.setAttribute('aria-label',form.dataset.kind==='case'?'案例正文':'新闻正文');
        doc.body.addEventListener('input',()=>{sync();remember();});
        // Safari may change an editable subtree without sending input to the body.
        const mutations=new MutationObserver(records=>{
            if(mode==='visual' && records.some(r=>r.addedNodes.length) && bodyHTML()!==baseline){
                cleanOffice(records.flatMap(r=>[...r.addedNodes]));
            }
            sync();
        });
        mutations.observe(doc.body,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['src','alt','href','style','align']});
        doc.addEventListener('editor-probe',()=>sandboxEvents=true,{once:true});
        doc.dispatchEvent(new Event('editor-probe'));
        if(sandboxEvents)doc.addEventListener('selectionchange',()=>{remember();updateFormat();});
        else {
            // Sandboxed WebKit suppresses even parent-installed event listeners.
            toolbar.querySelector('[data-action=plain]').onclick=plainDialog;
            setInterval(()=>{
                if(!doc.hasFocus()||busy||mode!=='visual')return;
                const s=doc.getSelection();
                if(s.rangeCount && !sameSelection(s)){remember();updateFormat();}
            },200);
        }
        doc.addEventListener('click',e=>{
            if(e.target.closest('a'))e.preventDefault();
            if(mode==='visual') selectImage(e.target.closest('img'));
        });
        doc.body.addEventListener('paste',paste);
        doc.addEventListener('dragover',e=>e.preventDefault());
        doc.addEventListener('drop',e=>{
            e.preventDefault();if(mode!=='visual'||busy)return;
            const pos=doc.caretRangeFromPoint?.(e.clientX,e.clientY);
            if(pos)range=pos;
            selectFiles(e.dataTransfer.files);
        });
        source.hidden=true;frame.hidden=false;controls();
    },{once:true});
    frame.srcdoc='<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
        +'<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src \'self\'; style-src \'self\' \'unsafe-inline\'; form-action \'none\'; base-uri \'none\'">'
        +'<link rel="stylesheet" href="/static/home/css/case-article.css?v=2">'
        +'<style>body{font:16px/1.9 sans-serif;margin:0;padding:20px;min-height:480px;outline:none;box-sizing:border-box}img{cursor:pointer}img:hover{outline:2px solid #b63730}</style>'
        +'</head><body class="case-article-body"></body></html>';
    function renderQueue() {
        const list=$('.case-image-list');list.replaceChildren();
        queue.forEach((item,index)=>{
            const label=document.createElement('label');
            label.textContent=item.file.name+'　'+(item.error||'图片说明');
            for(const key of ['caption','alt']) {
                const input=document.createElement('input');input.value=item[key];
                input.className='case-image-'+key;
                input.placeholder=key==='caption'?'图片说明':'替代文字（默认同图注）';
                input.oninput=()=>item[key]=input.value;label.append(input);
            }
            const remove=document.createElement('button');remove.type='button';remove.textContent='移除此项';
            remove.onclick=()=>{queue.splice(index,1);renderQueue();notify();};label.append(remove);list.append(label);
        });
        panel.hidden=!queue.length;
    }
    function selectFiles(input) {
        if(busy)return;
        queue=Array.from(input).map(file=>({file,caption:'',alt:'',error:''}));
        renderQueue();notify();
        if(queue.length) message('已选择 '+queue.length+' 张图片，请点击上传并插入。');
    }
    files.onchange=()=>selectFiles(files.files);

    async function upload() {
        if(!queue.length||busy)return;
        if(replace && queue.length!==1){message('替换时请选择一张图片。',true);return;}
        busy=true;controls();doc.body.contentEditable='false';
        panel.querySelectorAll('input,button').forEach(b=>b.disabled=true);
        const failed=[];
        try {
            for (const [index,item] of queue.entries()) {
                try {
                    message('正在上传 '+(index+1)+' / '+queue.length);
                    const data=new FormData();
                    data.append('_csrf',form.elements._csrf.value);data.append('image',item.file);
                    const res=await fetch(root.dataset.uploadUrl,{method:'POST',body:data});
                    const result=await res.json();
                    if(!res.ok || !/^\/content-image\/[a-f0-9]{32}$/.test(result.url))throw new Error(result.error||'上传失败');
                    if(replace) {
                        replace.src=result.url;replace.alt=item.alt||item.caption||replace.alt;
                        if(item.caption){selectImage(replace);$('.image-caption').value=item.caption;$('.image-caption').dispatchEvent(new Event('input'));}
                        selectImage(replace);replace=null;
                    } else {
                        doc.body.contentEditable='true';
                        if(item.next?.isConnected) {
                            range=doc.createRange();range.setStartBefore(item.next);range.collapse(true);
                        }
                        insert('<figure><img src="'+result.url+'" alt="'+esc(item.alt||item.caption)+'"><figcaption>'+esc(item.caption)+'</figcaption></figure><p><br></p>');
                        const placed=doc.querySelector('img[src="'+result.url+'"]')?.closest('figure');
                        for(const prev of failed)if(!prev.next)prev.next=placed;
                        doc.body.contentEditable='false';
                    }
                    sync();
                } catch(e) {item.error=e.message;failed.push(item);}
            }
        } finally {
            busy=false;queue=failed;files.value='';
            panel.querySelectorAll('input,button').forEach(b=>b.disabled=false);
            doc.body.contentEditable='true';controls();renderQueue();notify();
            message(failed.length?'还有 '+failed.length+' 张图片尚未插入正文，请重试或移除。':'图片已插入。',!!failed.length);
        }
    }
    function plainDialog(e){
        e.stopPropagation();
        const dialog=$('.plain-dialog'),area=dialog.querySelector('textarea');
        area.value='';
        dialog.showModal();area.focus();
    }
    $('.plain-cancel').onclick=()=>$('.plain-dialog').close();
    $('.plain-insert').onclick=()=>{
        const dialog=$('.plain-dialog'),text=dialog.querySelector('textarea').value;
        if(!text)return;
        dialog.close();
        try{insert(textHTML(text));message('已插入纯文本。');}
        catch(err){dialog.showModal();message(err.message,true);}
    };
    function replaceText() {
        const find=prompt('查找正文文字'); if(!find)return;
        const value=prompt('全部替换为（不跨段落）',find);
        if(value===null||value===find)return;
        const walker=doc.createTreeWalker(doc.body,NodeFilter.SHOW_TEXT);
        let n,count=0;
        while((n=walker.nextNode())) {
            if(!n.data.includes(find))continue;
            count+=n.data.split(find).length-1;n.data=n.data.split(find).join(value);
        }
        message('已替换 '+count+' 处。');sync();
    }
    const toolbar=$('.case-toolbar');
    toolbar.onmousedown=e=>{
        if(e.target.closest('button')){remember();e.preventDefault();}
    };
    function updateFormat(){
        if(!doc || mode!=='visual' || busy)return;
        const tag=(doc.queryCommandValue('formatBlock')||'').toLowerCase();
        for(const b of toolbar.querySelectorAll('[data-command]')){
            const {command,value}=b.dataset;
            if(['undo','redo','removeFormat','insertHorizontalRule'].includes(command))continue;
            const active=command==='formatBlock'?tag===value:doc.queryCommandState(command);
            b.setAttribute('aria-pressed',String(active));
        }
    }
    function commandClick(button){
        const {command,value}=button.dataset;
        restore();
        const before=doc.body.innerHTML;
        const ok=doc.execCommand(command,false,value||'');
        sync();remember();updateFormat();
        if(before!==doc.body.innerHTML)message('');
        else if(command==='bold'||command==='italic'){
            const label=button.textContent;
            message(doc.queryCommandState(command)?'已开启'+label+'，继续输入生效。要修改已有文字，请先选中。':'已关闭'+label+'。');
        }else if(command==='removeFormat')message('请选中要清除格式的文字；标题可改为“段落”。');
        else if(!ok)message(['undo','redo'].includes(command)?'没有可'+button.textContent+'的操作。':'请先在正文中定位或选中文字，再试一次。',true);
        else message('当前已是该格式，正文未变化。');
    }
    root.addEventListener('click',e=>{
        const b=e.target.closest('button');
        if(!b || !doc || busy)return;
        const {command,action}=b.dataset;
        if(command) {commandClick(b);return;}
        switch(action) {
            case 'full': root.classList.toggle('fullscreen');b.textContent=root.classList.contains('fullscreen')?'退出全屏':'全屏';break;
            case 'source':case 'preview':switchMode(mode===action?'visual':action);break;
            case 'link':{
                const url=prompt('链接地址（留空删除链接）','https://');if(url===null)return;
                if(url && !/^(https?:\/\/|\/(?!\/)|#|tel:|mailto:)/i.test(url)){message('链接地址不正确。',true);return;}
                restore();
                if(url && range.collapsed)insert('<a href="'+esc(url)+'">'+esc(url)+'</a>');
                else doc.execCommand(url?'createLink':'unlink',false,url);
                sync();break;
            }
            case 'plain':plain=!plain;b.setAttribute('aria-pressed',String(plain));break;
            case 'replace':replaceText();break;
            case 'image':case 'change-image':
                remember();replace=action==='change-image'?image:null;panel.hidden=false;files.focus();break;
            case 'cancel-image':replace=null;queue=[];files.value='';renderQueue();notify();message('已取消待插入图片。');break;
            case 'upload':upload();break;
            case 'delete-image':(image.closest('figure')||image).remove();selectImage(null);sync();break;
            case 'up':case 'down':{
                const f=figure();
                if(action==='up')f.previousElementSibling?.before(f);
                else f.nextElementSibling?.after(f);
                sync();break;
            }
        }
    });
})();
