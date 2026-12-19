// Read the document parts locally. No document data leaves the browser in preview.
(() => {
    'use strict';
    const MB=1024*1024;
    const invalid=()=>new Error('无法读取 Word 文件，请用 Word 或 WPS 另存为未加密的 .docx。');
    async function archive(file){
        if(!/\.docx$/i.test(file.name))throw new Error('仅支持 .docx，请将旧版 .doc 另存为 .docx。');
        if(file.size>32*MB)throw new Error('文件超过 32 MB，请先压缩图片或拆分文档。');
        const buf=await file.arrayBuffer(), view=new DataView(buf);
        const u16=p=>view.getUint16(p,true), u32=p=>view.getUint32(p,true);
        const decoder=new TextDecoder('utf-8',{fatal:true});
        // Standard DOCX is a single ZIP with stored or raw DEFLATE entries.
        let end=buf.byteLength-22;
        while(end>=0 && end>=buf.byteLength-65557 && u32(end)!==0x06054b50)end--;
        if(end<0 || end<buf.byteLength-65557 || u16(end+10)>4096)throw invalid();
        const entries=new Map();
        let offset=u32(end+16),remaining=48*MB;
        for(let i=0;i<u16(end+10);i++){
            if(offset+46>end || u32(offset)!==0x02014b50)throw invalid();
            const len=u16(offset+28);
            const name=decoder.decode(buf.slice(offset+46,offset+46+len));
            if(entries.has(name))throw invalid();
            entries.set(name,offset);
            offset+=46+len+u16(offset+30)+u16(offset+32);
        }
        if(!entries.has('word/document.xml') || entries.has('word/vbaProject.bin'))throw invalid();
        async function read(name,limit){
            const p=entries.get(name);
            if(p===undefined)throw invalid();
            const loc=u32(p+42), size=u32(p+24), packed=u32(p+20),method=u16(p+10);
            if(loc+30>end || u32(loc)!==0x04034b50 || (u16(p+8)&1))throw invalid();
            const start=loc+30+u16(loc+26)+u16(loc+28);
            if(size>limit || (remaining-=size)<0)throw new Error('文档内容或单张图片过大，请压缩图片或拆分后再导入。');
            if(start+packed>end || ![0,8].includes(method))throw invalid();
            const part=file.slice(start,start+packed);
            if(!method){
                if(packed!==size)throw invalid();
                return part;
            }
            let inflate;
            try{inflate=new DecompressionStream('deflate-raw');}
            catch{throw new Error('浏览器不支持本地解压，请使用新版 Safari 或 Chrome。');}
            const reader=part.stream().pipeThrough(inflate).getReader();
            const chunks=[];
            let total=0;
            while(true){
                const {done,value}=await reader.read();
                if(done)break;
                if((total+=value.length)>size){await reader.cancel();throw invalid();}
                chunks.push(value);
            }
            if(total!==size)throw invalid();
            return new Blob(chunks);
        }
        async function xml(name){
            const path='word/'+name;
            if(!entries.has(path))return null;
            const text=await (await read(path,5*MB)).text();
            if(/<!DOCTYPE|<!ENTITY/i.test(text))throw invalid();
            const document=new DOMParser().parseFromString(text,'application/xml');
            if(document.getElementsByTagName('parsererror').length)throw invalid();
            return document;
        }
        return {read,xml};
    }
    const children=(n,tag)=>Array.from(n?.children||[]).filter(el=>el.localName===tag);
    const child=(n,tag)=>children(n,tag)[0];
    const all=(n,tag)=>Array.from(n?.getElementsByTagNameNS('*',tag)||[]);
    const attr=(n,key='val')=>Array.from(n?.attributes||[]).find(a=>a.localName===key)?.value;
    const make=tag=>document.createElement(tag);

    const plain=node=>(node?.textContent||'').replace(/\s+/g,' ').trim();
    function articleFields(content,title,subtitle){
        // Exclude table cells, source lists and section labels from the lead.
        const lead=[...content.children].filter(n=>n.localName==='p' && n!==subtitle && !n.querySelector('img'))
            .map(plain).find(t=>t && !/[<>]|https?:\/\//i.test(t) && !/^(?:图|表)\s*\d/.test(t))||'';
        const excerpt=limit=>{
            if(lead.length<=limit)return lead;
            const prefix=lead.slice(0,limit);
            const end=prefix.search(/[。！？][^。！？]*$/);
            if(end>=20)return prefix.slice(0,end+1);
            const comma=prefix.search(/[，；][^，；]*$/);
            return (comma>=20?prefix.slice(0,comma):Array.from(lead).slice(0,limit-1).join(''))+'…';
        };
        const sub=plain(subtitle).replace(/（[^（）]*）$/,'').replace(/(\d)\s+年/g,'$1年').trim();
        const topic=title.replace(/(?:怎么选|如何选|怎么收费|多少钱|哪家好)[？?]?$/,'').split(/[：:，,｜|？?！!]/)[0].trim();
        const words=new Set();
        if(topic.length>=2 && topic.length<=20)words.add(topic);
        // Prefer phrases that actually occur near the title, then in section headings.
        const terms=/(?:广州)?(?:大型)?(?:厂房搬迁|工厂搬迁|企业搬迁|办公室搬迁|设备搬迁|日式搬家|居民搬家|同城搬家|跨市搬家|长途搬家|钢琴搬运|搬家)(?:公司|流程|注意事项|收费标准|费用|报价)?|(?:重型|大型|精密)?设备吊装|起重吊装|精密仪器搬运|家具拆装|打包收纳|资质核验|物品打包|新家还原|收费标准/g;
        for(const text of [title,sub,lead,...Array.from(content.querySelectorAll('h2,h3'),plain)]){
            for(const term of text.match(terms)||[]){
                if(words.size>=5)break;
                if(![...words].some(w=>w.includes(term)||term.includes(w)))words.add(term);
            }
            if(words.size>=5)break;
        }
        let seo=title;
        let detail=sub;
        if(title.length+sub.length>30){
            const phrases=[...new Set(sub.match(terms)||[])].slice(0,2);
            detail=phrases.length?(sub.match(/^\d{4}年/)?.[0]||'')+phrases.join('与'):'';
        }
        if(title && detail && !/[<>]/.test(detail) && title.length+detail.length<=32){
            seo+=(/[？?!！]$/.test(title)?'':/(怎么选|多少钱|哪家好|怎么收费)$/.test(title)?'？':'｜')+detail;
        }
        if(seo && !seo.includes('志远搬家') && seo.length<=45)seo+='｜志远搬家';
        return {title,sketch:excerpt(80),seo_title:seo,seo_keyword:[...words].join('，'),seo_content:excerpt(150)};
    }

    window.readWordDocument=async(file,imageLimit)=>{
        const zip=await archive(file);
        const doc=await zip.xml('document.xml');
        const body=child(doc.documentElement,'body');
        if(!body || doc.documentElement.localName!=='document')throw invalid();
        const rels=new Map(all(await zip.xml('_rels/document.xml.rels'),'Relationship').map(r=>[attr(r,'Id'),r]));
        const styles=new Map(all(await zip.xml('styles.xml'),'style').map(s=>[attr(s,'styleId'),s]));
        const numbering=await zip.xml('numbering.xml');
        const nums=new Map(all(numbering,'num').map(n=>[attr(n,'numId'),attr(child(n,'abstractNumId'))]));
        const definitions=new Map(all(numbering,'abstractNum').map(n=>[attr(n,'abstractNumId'),n]));
        const images=new Map(), warnings=new Set();
        const content=make('div');
        let titleNode,subtitle;
        function paragraphType(props,style,name){
            const defaults=child(style,'pPr');
            const num=child(props,'numPr')||child(defaults,'numPr');
            const numId=attr(child(num,'numId'));
            if(numId && numId!=='0'){
                const level=attr(child(num,'ilvl'))||'0';
                const def=children(definitions.get(nums.get(numId)),'lvl').find(n=>attr(n,'ilvl')===level);
                return attr(child(def,'numFmt'))==='bullet'?'ul':'ol';
            }
            if(name.startsWith('listbullet'))return 'ul';
            if(name.startsWith('listnumber'))return 'ol';
            const outline=attr(child(props,'outlineLvl')||child(defaults,'outlineLvl'));
            if(/^(title|标题|heading1|标题1)$/.test(name)||outline==='0')return 'h2';
            if(/^(heading|标题)[2-9]$/.test(name)||Number(outline)<9)return 'h3';
            if(['quote','intensequote','引用'].includes(name))return 'blockquote';
            return 'p';
        }
        async function picture(n,parent){
            const pic=all(n,'blip')[0]||all(n,'imagedata')[0];
            const rel=rels.get(attr(pic,'embed')||attr(pic,'id'));
            const target=(attr(rel,'Target')||'').replace(/^\/word\//,'');
            if(attr(rel,'TargetMode')==='External' || !/^media\/[^/\\]+\.(png|jpe?g|gif|webp)$/i.test(target)){
                warnings.add('存在外链图片或不支持的图形，未导入，请手动补图。');return;
            }
            if(!images.has(target)){
                if(images.size>=40)throw new Error('单次最多导入 40 张不同图片，请拆分文档。');
                const blob=await zip.read('word/'+target,imageLimit);
                const ext=target.split('.').pop().toLowerCase().replace('jpg','jpeg');
                const data=new File([blob],target.slice(6),{type:'image/'+ext});
                images.set(target,{file:data,nodes:[]});
            }
            const img=make('img');
            img.alt=attr(all(n,'docPr')[0],'descr')||'';
            images.get(target).nodes.push(img);
            parent.append(img);
        }
        async function inline(n,parent){
            for(const el of n.children){
                switch(el.localName){
                    case 't': parent.append(el.textContent);break;
                    case 'br':case 'cr':parent.append(make('br'));break;
                    case 'tab':parent.append('\u2003');break;
                    case 'drawing':case 'pict':await picture(el,parent);break;
                    case 'r':{
                        const props=child(el,'rPr');
                        const enabled=key=>child(props,key)&&!['0','false','off','none'].includes(attr(child(props,key)));
                        if(enabled('vanish'))break;
                        let dest=parent;
                        for(const [key,tag] of [['b','strong'],['i','em'],['u','u']]){
                            if(enabled(key)){const wrap=make(tag);dest.append(wrap);dest=wrap;}
                        }
                        await inline(el,dest);break;
                    }
                    case 'hyperlink':{
                        const href=attr(rels.get(attr(el,'id')),'Target')||'';
                        if(/^https?:\/\/[^\s\\]+$/i.test(href)){
                            const a=make('a');a.setAttribute('href',href);parent.append(a);await inline(el,a);
                        }else{
                            warnings.add('部分链接仅保留文字，请检查链接地址。');await inline(el,parent);
                        }
                        break;
                    }
                    case 'ins':case 'smartTag':case 'sdt':case 'sdtContent':case 'fldSimple':
                        await inline(el,parent);break;
                    case 'AlternateContent':case 'object':warnings.add('文档包含特殊对象，请检查预览并手动补充。');break;
                }
            }
        }
        async function blocks(n,parent){
            let list=null;
            for(const el of n.children){
                if(el.localName==='p'){
                    const props=child(el,'pPr'),id=attr(child(props,'pStyle')),style=styles.get(id);
                    const name=(attr(child(style,'name'))||id||'').replace(/\s/g,'').toLowerCase();
                    const type=paragraphType(props,style,name);
                    const isList=type==='ul'||type==='ol';
                    const p=make(isList?'li':type);
                    await inline(el,p);
                    if(!p.textContent.trim()&&!p.querySelector('img'))continue;
                    if(parent===content){
                        if(/^(title|标题)$/.test(name) && !titleNode)titleNode=p;
                        if(/^(subtitle|副标题)$/.test(name) && !subtitle)subtitle=p;
                    }
                    if(isList){
                        if(list?.localName!==type){list=make(type);parent.append(list);}
                        list.append(p);continue;
                    }
                    list=null;
                    if(!p.textContent.trim()&&p.querySelector('img')){
                        for(const img of [...p.querySelectorAll('img')]){
                            const figure=make('figure');figure.append(img,make('figcaption'));parent.append(figure);
                        }
                    }else parent.append(p);
                }else if(el.localName==='tbl'){
                    list=null;
                    const wrap=make('div'),table=make('table'),tbody=make('tbody');
                    wrap.className='editor-table';wrap.append(table);table.append(tbody);parent.append(wrap);
                    for(const row of children(el,'tr')){
                        const tr=make('tr');tbody.append(tr);
                        for(const cell of children(row,'tc')){
                            const td=make(child(child(row,'trPr'),'tblHeader')?'th':'td');
                            tr.append(td);await blocks(cell,td);
                        }
                    }
                    if(all(el,'vMerge').length||all(el,'gridSpan').length)warnings.add('表格包含合并单元格，已按普通单元格导入，请核对。');
                }else if(el.localName==='sdt'&&child(el,'sdtContent')){
                    list=null;await blocks(child(el,'sdtContent'),parent);
                }
            }
        }
        await blocks(body,content);
        if(!content.textContent.trim()&&!images.size)throw new Error('未找到可导入的正文或图片。');
        const first=content.firstElementChild;
        const text=plain(first);
        const matchesFile=text===file.name.replace(/\.docx$/i,'').trim();
        const onlyHeading=first?.matches('h2') && content.querySelectorAll(':scope > h2').length===1
            && !/^(?:第[一二三四五六七八九十\d]+[章节]|[一二三四五六七八九十\d]+[、.．])/.test(text);
        const isTitle=first?.matches('h2,p') && first.nextElementSibling && !first.querySelector('a,img,br')
            && text && text.length<=100 && !/[<>]/.test(text) && (first===titleNode || onlyHeading || matchesFile);
        if(isTitle)first.remove();
        const fields=articleFields(content,isTitle?text:'',subtitle);
        if(isTitle)content.prepend(first);
        return {content,images:[...images.values()],warnings:[...warnings],titleNode:isTitle?first:null,fields};
    };
})();
