(()=>{
'use strict';
const $=s=>document.querySelector(s),root=$('#flow'),role=root.dataset.role,admin=role==='admin',publisher=role!=='editor';
const has=k=>root.dataset.features.split(',').includes(k);
const api=async(op,data={})=>{
    const form=new FormData();form.set('op',op);form.set('_csrf',root.querySelector('input').value);
    for(const [k,v] of Object.entries(data)){
        if(k==='rows')for(const [id,revision] of Object.entries(v))form.set('rows['+id+']',revision);
        else form.set(k,v);
    }
    const r=await fetch(root.dataset.url,{method:'POST',body:form});
    const result=await r.json();if(!r.ok)throw new Error(result.error||'请求失败');
    return result;
};
const dialog=$('#flow-dialog'),pane=$('.flow-body'),foot=$('#flow-dialog footer');
function el(tag,text,cls){
    const n=document.createElement(tag);if(text!=null)n.textContent=text;if(cls)n.className=cls;return n;
}
function btn(label,fn,cls='secondary'){
    const b=el('button',label,cls);b.type='button';
    b.onclick=async()=>{b.disabled=true;try{await fn();}catch(e){alert(e.message);}finally{b.disabled=false;}};
    return b;
}
function field(parent,label,val='',kind='text'){
    const l=el('label',label),n=el(Array.isArray(kind)?'select':kind==='textarea'?'textarea':'input');
    if(n.tagName==='SELECT')for(const [k,v] of kind)n.add(new Option(v,k));
    if(n.tagName==='INPUT')n.type=kind;
    n.value=val;l.append(n);parent.append(l);return n;
}
function open(title){
    pane.replaceChildren();foot.replaceChildren();
    $('#flow-dialog h2').textContent=title;
    if(!dialog.open)dialog.showModal();
}
$('#flow-dialog header button').onclick=()=>dialog.close();
function link(t,url){
    const a=el('a',t);a.href=url;a.target='_blank';a.rel='noopener';return a;
}
const time=t=>new Date(Number(t)*1000).toLocaleString('zh-CN',{timeZone:'Asia/Shanghai',hour12:false});
const title=r=>(r.kind==='article'?'新闻':'案例')+' #'+r.doc_id;
const edit=r=>link(title(r),r.kind+'Edit?id='+r.doc_id);
const states={submitted:'待审核',approved:'已通过',returned:'已退回',revoked:'已撤销',waiting:'待发布',paused:'暂停',failed:'失败',cancelled:'已取消',done:'已发布'};
const names={publish:'上架',offline:'下架',category:'调整栏目',merge:'合并新闻'};
const form=$('form.studio'),docs=$('.docs');
const current=entries=>[...new Map([...entries].reverse().map(b=>[b.block_id,b])).values()];
const refresh=()=>location.reload();

function editorTools(){
    const toolbar=el('div',null,'workflow-tools');$('.paper').prepend(toolbar);
    if(!publisher)$('#publish').hidden=true;
    if(has('blocks'))toolbar.append(btn('插入公共资料',async()=>{
        const data=await api('overview');open('插入公共资料');
        pane.append(el('p','历史价格和项目事实请保留快照。跟随更新的内容应在公共资料中修改。'));
        const items=current(data.blocks);
        if(!items.length)pane.append(el('p','管理员可在发布协作 → 公共资料中新增。'));
        for(const b of items){
            const row=el('article');
            row.append(el('b',b.category+' / '+b.name),el('p',b.body+' '+b.expires));
            if(b.image){const img=el('img');img.src=b.image;row.append(img);}
            for(const live of [false,true])row.append(btn(live?'跟随更新':'保留快照（默认）',()=>{
                const section=el('section',null,'zy-block-'+(live?'live-'+b.block_id:'fixed'));
                section.append(el('h3',b.name),el('p',b.body));
                if(b.expires)section.append(el('p','有效期至：'+b.expires));
                if(b.image){const img=el('img');img.src=b.image;img.alt=b.name;section.append(img);}
                dialog.close();$('.case-editor').insert(section.outerHTML+'<p><br></p>');
            }));
            pane.append(row);
        }
    }));
    if(!has('team')&&!has('schedule'))return;
    toolbar.append(btn('审核与排期',async()=>{
        const doc=await form.saveWork();
        const data=await api('overview');
        const meta={kind:form.dataset.kind,id:doc.id,revision:doc.revision};
        const same=r=>r.kind===meta.kind&&r.doc_id==meta.id;
        const f=data.flows.find(same),task=data.tasks.find(t=>same(t)&&t.state==='waiting');
        open((doc.fields.title||'未命名')+' / V'+doc.revision);
        pane.append(el('p',f?states[f.state]+'　'+f.actor+'　'+f.note:'未送审'));
        const note=field(pane,'审核意见或保留原因','','textarea');
        const act=async(op,p={})=>{
            await api(op,{...meta,note:note.value,...p});
            dialog.close();$('#workflow-summary').textContent='操作成功，重新打开查看状态。';
        };
        if(has('team')){
            if(!['approved','submitted'].includes(f?.state))foot.append(btn('提交审核',()=>act('submit'),'primary'));
            if(publisher&&f?.state==='submitted')foot.append(btn('退回修改',()=>act('return')),btn('审核通过',()=>act('approve'),'primary'));
            if(publisher&&f?.state==='approved')foot.append(btn('撤销审批',()=>act('revoke'),'danger'));
        }
        if(task)pane.append(el('p','待发布：'+time(task.due)+' 北京时间'));
        if(publisher&&has('schedule')){
            if(task)foot.append(btn('取消排期',()=>act('cancel',{task:task.id}),'danger'));
            else {
                const due=field(pane,'北京时间','','datetime-local');
                const privacy=field(pane,'已核对当前版本的图片、来源与隐私','','checkbox');
                pane.append(el('small','改稿或撤销审批将暂停任务。试用环境须在发布协作页手动执行到期任务。'));
                foot.append(btn('确认排期',()=>act('schedule',{due:due.value,privacy:privacy.checked?1:0}),'primary'));
            }
        }
    }),el('small',''));
    toolbar.lastChild.id='workflow-summary';
}

function results(run,items,op,restored=false){
    open('批次 #'+run+' / '+names[op]);
    const failed={};let nav;
    for(const r of items){
        const spec=JSON.parse(r.request);
        pane.append(el('p',title(r)+'　'+r.outcome));
        if(r.outcome!=='成功'){failed[r.doc_id]=spec.revision;nav=spec.nav;}
    }
    if(Object.keys(failed).length&&!restored)foot.append(btn('仅重试失败项',()=>batch(items[0].kind,failed,op,nav)));
    if(!restored && items.some(r=>r.outcome==='成功'))foot.append(btn('恢复成功项',async()=>{
        if(!confirm('恢复本批操作前的内容和公开状态？有后续修改时整批停止。'))return;
        await api('undo',{id:run,confirm:1});refresh();
    },'danger'));
    foot.append(btn('完成并刷新',refresh));
}
function batch(kind,rows,op,nav){
    open('志远搬家 / '+names[op]+' '+Object.keys(rows).length+' 项');
    for(const [id,rev] of Object.entries(rows)){
        const row=el('p');
        row.append(edit({kind,doc_id:id}),'　V'+rev+' '+($('article[data-id="'+id+'"] h2')?.textContent||''));pane.append(row);
    }
    if(op==='category')pane.append(el('p','目标栏目 #'+nav+'　仅更新无改稿的已发布记录。'));
    const note=op!=='offline'?field(pane,'如有风险提示，请逐篇核对后填写保留原因','','textarea'):null;
    const checked=field(pane,'已核对清单、稿件内容及公开范围','','checkbox');
    foot.append(btn('确认执行',async()=>{
        if(!checked.checked)throw new Error('请先核对清单。');
        const r=await api('batch',{kind,rows,action:op,nav,confirm:1,privacy:1,reason:note?.value||''});
        results(r.run,r.items,op);
    },'primary'));
}
function listTools(){
    if(!publisher)docs.querySelectorAll('[data-act]').forEach(n=>n.remove());
    if(!admin)docs.querySelectorAll('[data-act=trash],[data-act=restore]').forEach(n=>n.remove());
    const kind=docs.dataset.save.endsWith('articleSave')?'article':'case';
    const merge=has('merge')&&kind==='article';
    if(!admin||(!merge&&!has('batch')))return;
    const bar=el('div',null,'workflow-tools');docs.before(bar);
    const chosen=()=>{
        const rows={};
        for(const box of docs.querySelectorAll('.choice:checked')){
            const {id,revision}=box.closest('article').dataset;rows[id]=revision;
        }
        if(!Object.keys(rows).length)throw new Error('请先勾选当前页的记录。');
        return rows;
    };
    for(const row of docs.querySelectorAll('article')){
        const n=el('input',null,'choice');n.type='checkbox';n.setAttribute('aria-label','选择 #'+row.dataset.id);row.prepend(n);
    }
    if(has('batch')){
        const nav=$('.filters [name=nav_id]').cloneNode(true);
        nav.options[0].textContent='目标栏目';nav.value='';
        bar.append(nav,btn('批量分类',()=>{if(!nav.value)throw new Error('请选择目标栏目');batch(kind,chosen(),'category',nav.value);}));
        for(const op of ['publish','offline'])bar.append(btn('批量'+names[op],()=>batch(kind,chosen(),op,0)));
    }

    if(merge)bar.append(btn('合并新闻',()=>{
        const rows=chosen();
        open('人工选择主文');
        pane.append(el('p','先在主文编辑页补入独有信息，预览并发布。回到列表刷新后选中主文和旧文。本操作不拼接正文。'));
        const choices=Object.keys(rows).map(id=>[id,'#'+id+' '+$('article[data-id="'+id+'"] h2').textContent]);
        const main=field(pane,'保留的已发布新闻','',[['','请选择'],...choices]);
        foot.append(btn('预览合并影响',async()=>{
            const id=main.value;
            const result=await api('merge',{rows,id});
            open('志远搬家 / 合并至新闻 #'+id);
            for(const item of result.items){
                const row=el('article');
                row.append(link((item.id==id?'保留':'301 跳转')+' #'+item.id+' '+item.title,item.url),el('p',item.text));pane.append(row);
            }
            for(const l of result.links)pane.append(el('p',l));
            foot.append(btn('确认主文已补充并合并',async()=>{
                const r=await api('merge',{rows,id,hash:result.hash});
                alert('合并完成，批次 #'+r.run);refresh();
            },'primary'));
        }));
    }));
}
function blockEditor(b={}){
    open('公共资料 / 编辑');
    const categories=['公司名称','地址','联系方式','套餐','服务范围','资质','平台二维码','常见问题','服务承诺'];
    const fields={category:field(pane,'类型',b.category||categories[0],categories.map(v=>[v,v])),
        name:field(pane,'名称',b.name),body:field(pane,'内容',b.body,'textarea'),
        image:field(pane,'二维码（本站已公开 /upload/ 或 /static/ 图片路径）',b.image),
        expires:field(pane,'有效期至',b.expires,'date')};
    foot.append(btn('预览影响',async()=>{
        const values={block_id:b.block_id||0};
        for(const [k,n] of Object.entries(fields))values[k]=n.value;
        const r=await api('block',values);
        open('志远搬家 / 变更预览');
        for(const [name,item] of [['当前',r.before],['拟更新',r.after]])if(item){
            pane.append(el('h3',name+'：'+item.name),el('p',[item.category,item.body,item.image,item.expires].join('　')));
        }

        pane.append(el('p','动态引用 '+r.affected.length+' 处，固定快照不变。关联稿件需要重新审核和排期。'));
        for(const page of r.affected)pane.append(link(page.title||'未命名',page.url),el('br'));
        foot.append(btn('返回修改',()=>blockEditor(values)),btn('确认更新',async()=>{
            await api('block',{...values,hash:r.hash});refresh();
        },'primary'));
    },'primary'));
}
async function home(){
    const data=await api('overview');
    const tabs=el('div',null,'workflow-tools'),panel=el('section',null,'panel');
    root.append(tabs,panel);
    const tab=(title,render)=>{
        const b=btn(title,()=>{
            tabs.querySelectorAll('button').forEach(n=>n.className='secondary');b.className='primary';
            panel.replaceChildren(el('h2',title));render();
            if(panel.children.length===1)panel.append(el('p','暂无记录。'));
        });tabs.append(b);
    };
    const line=(...values)=>{const r=el('article');r.append(...values);panel.append(r);};
    if(has('team'))tab('审核队列',()=>{
        for(const r of data.flows)line(edit(r),'　V'+r.revision+'　'+states[r.state]+'　'+r.actor+'　'+r.note);
    });
    if(has('schedule'))tab('定时发布',()=>{
        panel.append(el('p','北京时间。重新排期请打开对应稿件，核对最新版本后选择“审核与排期”。'));
        if(admin&&root.dataset.local==='1')panel.append(btn('试运行到期任务',async()=>{await api('tick');refresh();}));
        for(const t of data.tasks){
            line(edit(t),'　V'+t.revision+'　'+time(t.due)+'　'+states[t.state]+'　'+t.actor+'　'+t.error);
            if(publisher&&t.state==='waiting')panel.lastChild.append(btn('取消排期',async()=>{
                await api('cancel',{kind:t.kind,id:t.doc_id,revision:t.revision,task:t.id});refresh();
            }));
        }
    });
    if(has('blocks'))tab('公共资料',()=>{
        if(admin)panel.append(btn('新增资料',()=>blockEditor(),'primary'));
        panel.append(el('p','在编辑页选择“插入公共资料”，仅跟随更新的引用会联动。'));
        for(const b of current(data.blocks)){
            line(el('b',b.category+' / '+b.name),'　V'+b.id+'　'+b.expires,el('p',b.body||b.image));
            if(admin)panel.lastChild.append(btn('编辑',()=>blockEditor(b)),btn('历史版本',()=>{
                open('历史版本 / '+b.name);
                for(const old of data.blocks.filter(x=>x.block_id===b.block_id)){
                    pane.append(el('p','V'+old.id+' '+time(old.created)+' '+old.actor+' '+old.body+' '+old.expires+' '+old.image),
                        btn('载入旧版并预览',()=>blockEditor(old)));
                }
            }));
        }
    });

    if(admin&&(has('batch')||has('merge')))tab('批次与恢复',()=>{
        for(const r of data.runs)line('#'+r.id+'　'+names[r.operation]+'　'+time(r.created)+'　'+r.actor+'　',
            r.restored?'已恢复':btn('查看清单',async()=>results(r.id,(await api('steps',{id:r.id})).items,r.operation)));
    });
    if(admin&&has('team'))tab('账号管理',()=>{
        const account=(a={})=>{
            open('管理账号');
            const user=field(pane,'账号',a.username);user.disabled=!!a.username;
            const type=field(pane,'权限',a.role||'editor',[['editor','编辑'],['publisher','审核发布'],['disabled','停用']]);
            const password=field(pane,'密码（已有账号留空保持不变）','','password');password.autocomplete='new-password';
            foot.append(btn('确认保存',async()=>{
                await api('account',{username:user.value,role:type.value,password:password.value});refresh();
            },'primary'));
        };
        panel.append(btn('新增账号',()=>account(),'primary'));
        for(const a of data.users)line(a.username+'　'+({publisher:'审核发布',editor:'编辑',disabled:'停用'})[a.role],btn('管理',()=>account(a)));
    });
    if(admin)tab('操作记录',()=>{
        for(const r of data.logs)line(time(r.created)+'　'+r.actor+'　'+(names[r.action]||r.action)+'　'+r.subject+'　'+r.result);
    });
    tabs.firstChild?.click();
}
if(form)editorTools();else if(docs)listTools();else home().catch(e=>root.append(el('p',e.message)));
})();
