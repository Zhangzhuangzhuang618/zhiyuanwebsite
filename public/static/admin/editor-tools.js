(() => {
    'use strict';
    const form=document.querySelector('form.studio');
    const editor=form.querySelector('.case-editor');
    const modal=document.querySelector('#studio-modal');
    const body=modal.querySelector('#modal-body'),actions=modal.querySelector('#modal-actions');
    const field=k=>form.elements.namedItem(k);
    const make=(tag,text,cls)=>{
        const n=document.createElement(tag);
        if(text!=null)n.textContent=text;
        if(cls)n.className=cls;
        return n;
    };
    const button=(label,callback,cls='secondary')=>{
        const b=make('button',label,cls);b.type='button';
        b.onclick=async()=>{try{await callback();}catch(e){alert(e.message);}};
        return b;
    };
    const input=(parent,label,value='',type='text')=>{
        const l=make('label',label);
        const n=make(type==='area'?'textarea':'input');
        if(type!=='area')n.type=type;
        n.value=value;l.append(n);parent.append(l);return n;
    };
    const open=title=>{
        modal.classList.remove('wide');modal.querySelector('#modal-title').textContent=title;
        body.replaceChildren();actions.replaceChildren();
        if(!modal.open) modal.showModal();
    };
    const close=()=>modal.close();
    const esc=v=>v.replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const write=(k,v)=>{field(k).value=v;field(k).dispatchEvent(new Event('input',{bubbles:true}));};
    const safe=url=>/^(?:https?:\/\/[^/\s]+|\/(?!\/))[^\\\s]*$/i.test(url);
    function insert(html){
        close();editor.insert(html);
    }
    function preview(title,html,apply,back){
        open(title);
        const pane=make('div',null,'generated');
        // Only locally generated, escaped markup goes here, never pasted HTML.
        pane.innerHTML=html;body.append(pane);
        actions.append(button('返回修改',back),button('取消',close),button('应用到草稿',apply,'primary'));
    }
    function template(){
        const t=make('template');t.innerHTML=editor.content();
        const existing=t.content.querySelector('.case-outline');
        const selected=existing?.classList.contains('company')?'company':'house';
        const data={};
        for (const n of existing?.querySelectorAll('[class^="case-part-"]')||[]) {
            const key=n.className.slice(10);
            data[key]=n.querySelector('a')?.getAttribute('href')??n.querySelector('p')?.textContent??'';
        }
        let type=selected;
        const render=()=>{
            open('案例模板');
            const tabs=make('div',null,'studio-tabs');body.append(tabs);
            for(const [k,text] of [['house','家庭搬家'],['company','企业搬迁'],['free','自由编辑']]){
                tabs.append(button(text,()=>{if(k==='free'){close();return;}type=k;render();},type===k?'primary':'secondary'));
            }
            body.append(make('p','未填写的项目不会展示。原正文、照片保留，更新时仅替换模板区。自由编辑可直接返回正文。'));
            const grid=make('div',null,'tool-grid');body.append(grid);
            const labels={service:'服务类型',district:'服务地区',time:'服务时间',customer:'客户类型',background:'项目背景',challenge:'项目难点',solution:'解决方案',
                ...(type==='house'?{pack:'分类打包',move:'搬运过程',restore:'新家还原'}:{process:'作业过程'}),
                result:'交付结果',source:'公开核验来源',product:'关联服务',related:'关联案例'};
            for (const [key,title] of Object.entries(labels)){
                const n=input(grid,title,data[key]||'',/background|challenge|solution|pack|move|restore|process|result/.test(key)?'area':'text');
                if(key==='district' && type==='house')n.placeholder='仅填写至区，例如广州市天河区';
                if(key==='source')n.placeholder='已获准公开的 https:// 链接';
                if(key==='product')n.placeholder='/detail/products15.html';
                if(key==='related')n.placeholder='/detail_cases编号.html';
                n.oninput=()=>data[key]=n.value;
            }
            actions.append(button('取消',close),button('预览模板',()=>{
                let html='';
                for(const [k,title] of Object.entries(labels)){
                    const v=data[k]?.trim();if(!v)continue;
                    if(type==='house' && k==='district' && !/^[\p{Script=Han}]{2,18}(区|县|市)$/u.test(v))throw new Error('住宅区域仅填写到区、县或市。');
                    let text=esc(v);
                    if(['source','product','related'].includes(k)){
                        if(!safe(v) || (k==='source' && !/^https:\/\//i.test(v)) ||
                          (k==='product' && !/^\/detail\/products\d+\.html$/.test(v)) ||
                          (k==='related' && !/^\/detail_cases\d+\.html$/.test(v))) throw new Error('请检查'+title+'网址。');
                        text='<a href="'+text+'">查看'+title+'</a>';
                    }
                    html+='<div class="case-part-'+k+'"><h3>'+title+'</h3><p>'+text+'</p></div>';
                }
                if(!html)throw new Error('请至少填写一项。');
                const result='<section class="case-outline '+type+'">'+html+'</section>';
                preview('模板区预览（原正文保留）',result,()=>{
                    if(existing && !confirm('替换上次生成的模板区？请先确认该区域没有另加的内容。'))return;
                    close();editor.outline(result);
                },render);
            },'primary'));
        };
        render();
    }

    function wordFields(doc){
        const existing=make('template');
        existing.innerHTML=editor.content();
        if(existing.content.textContent.trim() || existing.content.querySelector('img,table,hr,figure')){
            body.append(make('p','已有正文，仅追加文档，不修改稿件信息。'));
            return ()=>{};
        }
        const currentTitle=field('title').value.trim();
        const {content,titleNode,fields:suggestions}=doc;
        const sameTitle=titleNode && (!currentTitle || currentTitle===titleNode.textContent.trim());
        if(sameTitle)titleNode.remove();
        if(currentTitle && !sameTitle)suggestions.seo_title=currentTitle;
        const labels={title:'标题',sketch:'列表摘要',seo_title:'SEO 标题',seo_keyword:'SEO 关键词',seo_content:'SEO 描述'};
        const edits=[];
        body.append(make('p','以下内容仅填入空白栏，可修改或清空。请核对摘要、关键词和可公开范围。'));
        if(!titleNode)body.append(make('p','未识别出独立主标题，首段已保留。请核对标题。','muted'));
        else if(!sameTitle)body.append(make('p','标题栏已有不同内容，文档首行保留在正文中。','muted'));
        for(const [key,label] of Object.entries(labels)){
            if(field(key).value.trim())continue;
            const control=input(body,label,suggestions[key],['sketch','seo_content'].includes(key)?'area':'text');
            if(control.localName==='textarea')control.rows=3;
            edits.push([key,control]);
        }
        if(sameTitle){
            const keep=input(body,'同时在正文保留原文标题','','checkbox');
            const titleEdit=edits.find(([key])=>key==='title')?.[1];
            const syncTitle=()=>{
                const empty=titleEdit && !titleEdit.value.trim();
                keep.disabled=!!empty;
                if(keep.checked || empty)content.prepend(titleNode);
                else titleNode.remove();
            };
            keep.onchange=syncTitle;
            if(titleEdit)titleEdit.oninput=syncTitle;
        }
        return ()=>{
            for(const [key,control] of edits){
                const value=control.value.trim();
                if(value && !field(key).value.trim())write(key,value);
            }
        };
    }
    function word(){
        editor.requireVisual();
        open('导入 Word');
        const file=input(body,'选择 Word 文档（.docx，最多 32 MB）','','file');
        file.accept='.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        body.append(make('p','在本机解析，不上传原文件。空白正文可自动提取标题、摘要和 SEO 信息；已有正文时仅追加。'));
        const info=make('p');info.setAttribute('role','status');body.append(info);
        const urls=[];
        modal.addEventListener('close',()=>{
            urls.forEach(url=>URL.revokeObjectURL(url));
            if(!modal.open)actions.replaceChildren();
        },{once:true});
        const previewButton=button('预览导入',async()=>{
            if(!file.files.length){info.textContent='请选择 .docx 文件。';return;}
            file.disabled=previewButton.disabled=true;
            info.textContent='正在读取正文和图片…';
            try{
                const doc=await window.readWordDocument(file.files[0],Number(editor.dataset.limit));
                const {content,images,warnings}=doc;
                if(!info.isConnected)return;
                for(const image of images){
                    const url=URL.createObjectURL(image.file);urls.push(url);
                    for(const node of image.nodes)node.src=url;
                    const img=image.nodes[0];
                    try{await img.decode();}catch{throw new Error('无法预览图片 '+image.file.name+'，请更换后重试。');}
                    if(img.naturalWidth*img.naturalHeight>16000000)throw new Error('图片 '+image.file.name+' 超过 1600 万像素，请先缩小。');
                    if(!info.isConnected)return;
                }
                open('Word 导入预览');
                body.append(make('b',file.files[0].name));
                const applyFields=wordFields(doc);
                if(images.length)body.append(make('p','共 '+images.length+' 张不同图片。导入使用内嵌原图，可能包含 Word 中被裁剪或遮挡的部分。请核对后再上传，发布前须在素材库核准。'));
                for(const warning of warnings)body.append(make('p',warning,'danger'));
                const progress=make('p');progress.setAttribute('role','status');
                content.className='generated case-article-body';
                content.onclick=e=>{if(e.target.closest('a'))e.preventDefault();};
                body.append(progress,content);
                const cancel=button('取消',close);
                const apply=button('确认导入正文',async()=>{
                    const closeButton=modal.querySelector('#close-modal');
                    const prevent=e=>e.preventDefault();
                    modal.addEventListener('cancel',prevent);
                    apply.disabled=cancel.disabled=closeButton.disabled=true;
                    try{
                        editor.requireVisual();
                        for(const [index,image] of images.entries()){
                            if(image.uploaded)continue;
                            progress.textContent='正在上传图片 '+(index+1)+' / '+images.length;
                            const {url}=await api('upload',{},image.file);
                            if(!/^\/content-image\/[a-f0-9]{32}$/.test(url))throw new Error('未取得有效图片地址。');
                            image.uploaded=url;
                        }
                        if(!progress.isConnected || !modal.open)return;
                        for(const image of images)for(const node of image.nodes)node.src=image.uploaded;
                        editor.appendWord(content.innerHTML,images.length);
                        applyFields();
                        close();
                        editor.querySelector('.case-canvas').contentDocument.body.focus({preventScroll:true});
                    }catch(e){
                        progress.textContent='未插入正文。'+e.message+' 已上传的图片留在素材库，本次重试不会重复上传。';
                        progress.className='danger';body.scrollTop=0;
                        apply.textContent='重试导入';
                    }finally{
                        modal.removeEventListener('cancel',prevent);
                        apply.disabled=cancel.disabled=closeButton.disabled=false;
                    }
                },'primary');
                actions.append(cancel,apply);
            }catch(e){
                file.disabled=previewButton.disabled=false;
                info.textContent=e instanceof TypeError || e instanceof RangeError?'文档损坏或格式不受支持，请重新另存为 .docx。':e.message;
            }
        },'primary');
        actions.append(button('取消',close),previewButton);
    }
    function markdown(){
        open('导入 Markdown');
        const area=input(body,'支持标题、段落、粗体、链接、引用和列表。图片请从本站素材库插入。','','area');
        area.rows=11;
        const inline=s=>esc(s).replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>')
            .replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+|\/(?!\/)[^)\s]+)\)/g,'<a href="$2">$1</a>');
        const build=()=>{
            let html='',list='';
            for(const line of area.value.split(/\r?\n/)){
                const m=line.match(/^(#{1,6}|>|[-*+]|\d+\.)\s+(.+)$/);
                const kind=m?.[1]||'',tag=kind.startsWith('#')?(kind.length<3?'h2':'h3'):kind==='>'?'blockquote':kind?'li':'p';
                const next=tag==='li'?(/\d/.test(kind)?'ol':'ul'):'';
                if(list!==next){if(list)html+='</'+list+'>';if(next)html+='<'+next+'>';list=next;}
                if(line.trim())html+='<'+tag+'>'+inline(m?.[2]||line)+'</'+tag+'>';
            }
            return html+(list?'</'+list+'>':'');
        };
        const original=body.firstElementChild;
        const show=()=>{
            body.replaceChildren(original);
            actions.replaceChildren(button('取消',close),button('预览导入',()=>{
                const html=build();if(!html)throw new Error('请粘贴 Markdown。');
                preview('导入预览',html,()=>insert(html),show);
            },'primary'));
        };show();
    }
    function table(){
        open('插入表格');
        const rows=input(body,'行数（含表头，2–30）','4','number');
        const cols=input(body,'列数（2–10）','3','number');
        actions.append(button('生成表格',()=>{
            const r=+rows.value,c=+cols.value;
            if(!Number.isInteger(r)||!Number.isInteger(c)||r<2||r>30||c<2||c>10)throw new Error('请检查行列数。');
            insert('<div class="editor-table"><table><tbody><tr>'+'<th>表头</th>'.repeat(c)+'</tr>'+
                ('<tr>'+'<td><br></td>'.repeat(c)+'</tr>').repeat(r-1)+'</tbody></table></div><p><br></p>');
        },'primary'));
    }

    const api=async(op,params={},file=null)=>{
        const data=new FormData();data.set('_csrf',field('_csrf').value);data.set('op',op);
        for(const [key,value] of Object.entries(params))data.set(key,value);
        if(file)data.set('image',file);
        const response=await fetch(file?editor.dataset.uploadUrl:form.dataset.base+'/assets',{method:'POST',body:data});
        const json=await response.json();
        if(!response.ok)throw new Error(json.error||'请求失败。');
        return json;
    };
    const url=token=>'/content-image/'+token;
    const thumb=item=>{const img=make('img');img.src=url(item.token);img.alt=item.filename;return img;};
    function library(){
        let page=0, selected=new Map(),query={};
        const list=async()=>{
            open('站内素材库');modal.classList.add('wide');
            const tools=make('div',null,'asset-filters');body.append(tools);
            for(const [k,text] of Object.entries({service:'服务',taken:'拍摄日期',tags:'标签',filename:'文件名'})){
                const box=input(tools,text,query[k]||'',k==='taken'?'date':'text');
                box.name=k;
                box.oninput=()=>query[k]=box.value;
            }
            tools.append(button('查找',()=>{page=0;return list();},'primary'));
            const uploader=input(body,'批量上传（默认未核准；转为静态 WebP，动图仅保留首帧）','','file');
            uploader.accept='image/jpeg,image/webp,image/png,image/gif';uploader.multiple=true;
            uploader.onchange=async()=>{
                uploader.disabled=true;
                const errors=[];
                for(const file of uploader.files){
                    try {await api('upload',{},file);}catch(e){errors.push(file.name+'：'+e.message);}
                }
                if(errors.length)alert(errors.join('\n'));
                query={};page=0;await list();
            };
            const grid=make('div',null,'assets-grid');body.append(grid);
            const {items}=await api('list',{...query,page});
            if(!grid.isConnected)return;
            const info=make('span');
            const count=()=>info.textContent='已选 '+selected.size+' 张，按选中顺序插入';
            if(!items.length)grid.append(make('p','暂无符合条件的素材。'));
            for(const a of items.slice(0,24)){
                const card=make('div',null,'asset');
                const label=make('label'),check=make('input');check.type='checkbox';check.checked=selected.has(a.token);
                check.onchange=()=>{if(check.checked)selected.set(a.token,a);else selected.delete(a.token);count();};
                label.append(thumb(a),check,' '+a.filename);card.append(label,make('small',(a.approved?'可公开':'未核准')+'　'+a.service+' '+a.tags));
                card.append(button('管理 / 修图',()=>edit(a)),button('设封面',()=>{write('image',url(a.token));close();}),button('分享图',()=>{write('share_image',url(a.token));close();}));
                grid.append(card);
            }
            count();actions.append(info);
            if(page)actions.append(button('上一页',()=>{page--;return list();}));
            if(items.length>24)actions.append(button('下一页',()=>{page++;return list();}));
            const layout=make('select');layout.setAttribute('aria-label','图片排版');
            for(const [value,label] of [['single','单图'],['pair','双图并排'],['nine','九宫格'],['slides','滑动轮播']])layout.add(new Option(label,value));
            actions.append(layout,button('插入正文',()=>{
                const n=selected.size,l=layout.value;
                if(!n || (l==='pair' && n!==2) || (l==='nine' && (n<2||n>9)) || (l==='slides' && n<2))
                    throw new Error('双图请选择 2 张，九宫格 2–9 张，轮播至少 2 张。');
                const figures=[...selected.keys()].map(k=>'<figure><img src="'+url(k)+'" alt=""><figcaption></figcaption></figure>').join('');
                insert((l==='single'?figures:'<div class="gallery-'+l+'">'+figures+'</div>')+'<p><br></p>');
            },'primary'));
        };

        const edit=async a=>{
            const {usage}=await api('usage',{token:a.token});
            open(a.filename);
            body.append(make('p',usage.length?'正在引用：'+usage.join('；')+'。编辑后另存，不更改原文。':'暂无在用页面，历史版本仍保留。'));
            const meta=make('div',null,'tool-grid');body.append(meta);
            const service=input(meta,'服务',a.service),taken=input(meta,'拍摄日期',a.taken,'date'),tags=input(meta,'标签',a.tags);
            const saveMeta=token=>api('edit',{token,service:service.value,taken:taken.value,tags:tags.value});
            const canvas=make('canvas');body.append(canvas);
            const img=thumb(a);await img.decode();
            let modified=false;
            function mark(value){
                modified=value;
                const approve=actions.querySelector('.approve-original');
                if (approve)approve.disabled=value;
            }
            const reset=()=>{
                mark(false);
                const ratio=Math.min(1,2400/Math.max(img.naturalWidth,img.naturalHeight));
                canvas.width=Math.max(1,Math.round(img.naturalWidth*ratio));canvas.height=Math.max(1,Math.round(img.naturalHeight*ratio));
                canvas.getContext('2d').drawImage(img,0,0,canvas.width,canvas.height);
            };
            reset();
            const bar=make('div',null,'studio-tabs');body.append(bar);
            const mode=make('select');mode.add(new Option('拖选打码','mask'));mode.add(new Option('拖选裁剪','crop'));
            const copy=()=>{const c=make('canvas');c.width=canvas.width;c.height=canvas.height;c.getContext('2d').drawImage(canvas,0,0);return c;};
            const point=e=>{
                const r=canvas.getBoundingClientRect();
                return [Math.min(canvas.width,Math.max(0,Math.round((e.clientX-r.left)*canvas.width/r.width))),
                    Math.min(canvas.height,Math.max(0,Math.round((e.clientY-r.top)*canvas.height/r.height)))];
            };
            let start,backup;
            canvas.onpointerdown=e=>{canvas.setPointerCapture(e.pointerId);start=point(e);backup=copy();};

            function box(e){
                const [x,y]=point(e);
                return [Math.min(x,start[0]),Math.min(y,start[1]),Math.abs(x-start[0]),Math.abs(y-start[1])];
            }
            const undo=()=>{const ctx=canvas.getContext('2d');ctx.clearRect(0,0,canvas.width,canvas.height);ctx.drawImage(backup,0,0);};
            canvas.onpointermove=e=>{
                if(!start)return;
                undo();const ctx=canvas.getContext('2d');
                ctx.fillStyle='rgba(28,93,175,0.38)';ctx.fillRect(...box(e));
            };
            canvas.onpointercancel=()=>{if(start)undo();start=null;};
            canvas.onpointerup=e=>{
                if(!start)return;
                const [x,y,w,h]=box(e);start=null;undo();if(w<2||h<2)return;
                mark(true);
                const ctx=canvas.getContext('2d');
                if(mode.value==='crop'){canvas.width=w;canvas.height=h;ctx.drawImage(backup,-x,-y);}
                else{ctx.fillStyle='#171b21';ctx.fillRect(x,y,w,h);}
            };
            bar.append(mode,button('旋转 90°',()=>{
                mark(true);const tmp=copy();canvas.width=tmp.height;canvas.height=tmp.width;
                const ctx=canvas.getContext('2d');ctx.save();ctx.translate(canvas.width,0);ctx.rotate(Math.PI/2);ctx.drawImage(tmp,0,0);ctx.restore();
            }),button('添加水印',()=>{
                const text=prompt('水印文字','志远搬家');if(!text)return;
                mark(true);const ctx=canvas.getContext('2d');ctx.font='bold '+Math.max(10,canvas.width/25)+'px sans-serif';
                ctx.fillStyle='#ffffffdd';ctx.shadowBlur=5;ctx.shadowColor='black';ctx.textAlign='right';
                ctx.fillText(text,canvas.width*.94,canvas.height*.91,canvas.width*.8);ctx.shadowBlur=0;
            }),button('重置画布',reset));
            body.append(make('small','在图上拖选矩形。打码使用实色遮盖。另存会压缩至最长边 2400 像素以内。'));
            actions.append(button('返回',list),button('保存资料',async()=>{await saveMeta(a.token);await list();}));
            if(!a.approved)actions.append(button('核准原图公开',async()=>{
                if(modified)throw new Error('请先另存处理后的图片。');
                if(!confirm('确认原素材已获得公开授权并完成脱敏？此操作不保存画布修改，需打码请先另存新图。'))return;
                await saveMeta(a.token);await api('approve',{token:a.token,confirm:1});await list();
            },'secondary approve-original'));
            if(!usage.length)actions.append(button('移出素材库',async()=>{
                if(!confirm('只移出素材库，保留历史文件。确认？'))return;
                await api('archive',{token:a.token,confirm:1});selected.delete(a.token);await list();
            },'danger'));
            actions.append(button('另存新图',async()=>{
                const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/webp',.84));
                if(!blob)throw new Error('无法生成图片。');
                const result=await api('upload',{},new File([blob],'处理版-'+a.filename.replace(/\.[^.]+$/,'')+'.webp',{type:blob.type}));
                await saveMeta(result.url.split('/').pop());query={};page=0;await list();
            },'primary'));
        };
        return list();
    }

    const bar=make('div',null,'studio-tabs extras');
    if(form.dataset.kind==='case')bar.append(button('案例模板',template));
    bar.append(button('素材库',library),button('表格',table),button('段首缩进',()=>editor.format('indent')),
        button('强调红',()=>editor.format('red')),button('强调蓝',()=>editor.format('blue')),
        button('导入 Markdown',markdown),button('导入 Word',word));
    editor.prepend(bar);
    const snippet=document.querySelector('#search-sample');
    function sample(){
        snippet.replaceChildren(make('b',field('seo_title').value||field('title').value||'搜索标题'),
            make('p',field('seo_content').value||field('sketch').value||'描述未填写，沿用前台规则'));
        const src=field('share_image').value||field('image').value;
        if(/^\/(content-image|static|upload)\//.test(src)){
            const pic=make('img');pic.src=src;pic.alt='分享图示意';snippet.append(pic);
        }
    }
    form.addEventListener('input',e=>{if(e.target.name)sample();});sample();
    editor.addEventListener('refresh-snippet',sample);
    document.querySelector('#share-pick').onclick=library;
    editor.review=async(record,post)=>{
        const anchor=make('div','正在核对已发布内容…');
        body.prepend(anchor);
        const response=await fetch(form.dataset.base+'/publicationCheck?kind='+form.dataset.kind+'&id='+record.id+'&revision='+record.revision,{cache:'no-store'});
        const result=await response.json();
        if(!response.ok)throw new Error(result.error);
        if(!modal.open||!anchor.isConnected)return;
        anchor.remove();
        const section=make('section',null,'review');
        section.append(make('h3','发布核对'));
        body.prepend(section);
        if(!result.notes.length) section.append(make('p','未命中当前文字规则。请人工核对图片、客户隐私与外部核验链接。'));
        for(const n of result.notes){
            const line=make('p',n.text);
            if(n.url){const a=make('a',' 查看原文 ↗');a.href=n.url;a.target='_blank';a.rel='noopener';line.append(a);}
            line.append(button('返回修改',()=>{
                close();const target=field(n.field);
                const parent=target.closest('details');if(parent)parent.open=true;
                (target.hidden?document.querySelector('.case-canvas'):target).focus();
            }));
            section.append(line);
        }

        const reason=result.notes.length?input(section,'保留以上内容的原因（仅后台记录）','','area'):null;
        for(const [href,label] of Object.entries(result.links))section.append(button('插入内链：'+label,()=>insert('<a href="'+href+'">'+esc(label)+'</a>')));
        const pending=new Set();
        for(const a of result.assets){
            const item=make('div',null,'asset-review');
            const pic=thumb(a);pic.onclick=()=>pic.classList.toggle('zoom');
            item.append(pic,make('span',a.filename));
            if(!Number(a.approved)||Number(a.archived)){
                pending.add(a.token);
                if(a.archived)item.append(make('span','已移除，请更换图片'));
                else {
                    const approve=button('核准公开',async()=>{
                        if(!confirm('请确认此图已经脱敏且获准公开。'))return;
                        await api('approve',{token:a.token,confirm:1});
                        pending.delete(a.token);approve.replaceWith('已核准');check.checked=false;validate();
                    });
                    item.append(approve);
                }
            }else item.append('已核准');
            section.append(item);
        }
        if(!post)actions.append(button('返回编辑',close));
        const label=make('label'),check=make('input');check.type='checkbox';
        label.append(check,' 已核对图片、核验链接、客户隐私和公开范围');
        const submit=button('确认发布',()=>post(reason?.value.trim()||''),'primary');
        function validate(){submit.disabled=!check.checked||pending.size>0||!!(reason&&!reason.value.trim());}
        check.onchange=validate;
        if(reason)reason.oninput=validate;
        validate();
        if(post)actions.append(label,button('取消',close),submit);
    };
})();
