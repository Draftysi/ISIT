(() => {
    const $ = id => document.getElementById(id);
    const form = $('fullSearchForm'), input = $('fullSearchQuery'), results = $('fullSearchResults');
    const meta = $('fullSearchMeta'), facets = $('searchFacets'), suggestions = $('searchSuggestions');
    const prev = $('searchPrev'), next = $('searchNext'), page = $('searchPage');
    const size = 10;
    let offset = 0, serial = 0, suggestSerial = 0, debounce, criteria = null;
    const statusNames = {active:'Активные',done:'Завершённые',cancelled:'Отменённые'};
    // Никогда не вставляем HTML ответа в DOM. Разрешены только созданные нами mark и текст.
    function decode(text) {
        return text.replace(/&(?:amp|lt|gt|quot|apos|#\d+|#x[0-9a-f]+);/gi, entity => {
            const map = {'&amp;':'&','&lt;':'<','&gt;':'>','&quot;':'"','&apos;':"'"};
            if (map[entity]) return map[entity];
            const n = entity[2]?.toLowerCase() === 'x' ? parseInt(entity.slice(3,-1),16) : parseInt(entity.slice(2,-1),10);
            return Number.isInteger(n) && n >= 0 && n <= 0x10ffff ? String.fromCodePoint(n) : entity;
        });
    }
    function highlight(target, fragment, fallback) {
        if (typeof fragment !== 'string') { target.textContent = fallback || ''; return; }
        let marked = false;
        for (const piece of fragment.split(/(<mark>|<\/mark>)/g)) {
            if (piece === '<mark>') { marked = true; continue; }
            if (piece === '</mark>') { marked = false; continue; }
            if (marked) { const mark = document.createElement('mark'); mark.textContent = decode(piece); target.append(mark); }
            else target.append(document.createTextNode(decode(piece)));
        }
    }
    function parameters() {
        const p = new URLSearchParams({q: input.value.trim()});
        if ($('fullSearchStatus').value) p.set('status',$('fullSearchStatus').value);
        if ($('fullSearchRoom').value) p.set('room_id',$('fullSearchRoom').value);
        return p;
    }
    async function run() {
        if (!criteria || !token) return;
        const req = ++serial, activeToken = token;
        const p = new URLSearchParams(criteria); p.set('limit',size); p.set('offset',offset);
        results.replaceChildren(); facets.textContent=''; meta.textContent='Поиск…'; prev.disabled=next.disabled=true;
        try {
            const data = await api('/api/search?'+p);
            if (req !== serial || token !== activeToken) return;
            meta.textContent = `${data.engine === 'opensearch' ? 'OpenSearch' : 'PostgreSQL (упрощённый режим)'} · найдено: ${data.total} · ${data.took_ms} мс${data.message ? ' · '+data.message : ''}`;
            const buckets = data.aggregations || {};
            const labels = (b, names) => (b || []).map(x => `${names[x.key] || x.key}: ${x.doc_count}`).join(', ');
            const roomNames = Object.fromEntries(rooms.map(r=>[r.id,r.room_number]));
            facets.textContent = `Статусы: ${labels(buckets.statuses,statusNames)||'—'}. Комнаты: ${labels(buckets.rooms,roomNames)||'—'}.`;
            for (const row of data.results) {
                const article = document.createElement('article'); article.className='search-result';
                const title = document.createElement('h3'); highlight(title,row.highlight?.title?.[0],row.title); article.append(title);
                const room = document.createElement('p'); highlight(room,row.highlight?.room_title?.[0],row.room_title); article.append(room);
                const desc = document.createElement('p'); highlight(desc,row.highlight?.description?.[0],row.description); article.append(desc);
                const info = document.createElement('small'); info.textContent = `№${row.id} · ${row.status} · ${row.starts_at.replace('T',' ')}${row.score == null ? '' : ' · score '+Number(row.score).toFixed(3)}`; article.append(info); results.append(article);
            }
            page.textContent=String(Math.floor(offset/size)+1); prev.disabled=offset===0; next.disabled=offset+size>=data.total || offset+size>=10000;
        } catch(e) { if(req===serial && token===activeToken) meta.textContent=e.message; }
    }
    form.addEventListener('submit', e=>{e.preventDefault();clearTimeout(debounce);suggestSerial++;suggestions.replaceChildren();criteria=parameters();offset=0;run();});
    prev.addEventListener('click',()=>{offset=Math.max(0,offset-size);run();});
    next.addEventListener('click',()=>{offset+=size;run();});
    input.addEventListener('input',()=>{
        clearTimeout(debounce); const seq=++suggestSerial; suggestions.replaceChildren();
        if(input.value.trim().length<2||!token)return;
        debounce=setTimeout(async()=>{
            const activeToken=token;
            try{const data=await api('/api/search/suggest?'+parameters());if(seq!==suggestSerial||token!==activeToken)return;
                for(const row of data.results){const b=document.createElement('button');b.type='button';b.textContent=row.title;b.onclick=()=>{input.value=row.title;form.requestSubmit();};suggestions.append(b);}
            }catch(e){if(seq===suggestSerial)suggestions.replaceChildren();}
        },300);
    });
    document.addEventListener('search-rooms',()=>{const select=$('fullSearchRoom');select.replaceChildren(new Option('Все комнаты',''));for(const r of rooms)select.add(new Option(r.name||r.room_number,String(r.id)));});
    document.addEventListener('search-reset',()=>{serial++;suggestSerial++;clearTimeout(debounce);criteria=null;offset=0;form.reset();suggestions.replaceChildren();results.replaceChildren();meta.textContent=facets.textContent='';prev.disabled=next.disabled=true;page.textContent='1';});
    // showApp may have started before this script loaded; initialize from current rooms too.
    if(rooms.length) document.dispatchEvent(new Event('search-rooms'));
})();
