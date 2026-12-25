(() => {
    const $ = id => document.getElementById(id);
    async function run(button, target, fn) {
        const session = token;
        button.disabled = true;
        target.textContent = 'AI обрабатывает запрос…';
        try { const text = await fn(session); if (token === session) target.textContent = text; }
        catch (err) { if (token === session) target.textContent = 'Ошибка: ' + err.message; }
        finally { button.disabled = false; }
    }
    window.aiBooking = (id, mode, button) => run(button, $('aiOutput'), async () => {
        const r = await api('/api/bookings/' + Number(id) + '/ai/' + mode, 'POST', {});
        let text = r.text;
        if (mode === 'classify') text = 'Рекомендация: ' + r.value.priority + '; теги: ' + r.value.tags.join(', ') + '. ' + r.value.reason;
        if (mode === 'agenda') text = r.value.items.map((v,i) => (i+1) + '. ' + v).join('\n');
        return 'Бронирование №' + id + ' • ' + r.cache + '\n' + text;
    });
    $('aiDescribe').addEventListener('click', e => run(e.currentTarget,$('aiDescription'), async () => {
        const r = await api('/api/ai/describe','POST',{title:$('subject').value});
        return r.text + ' (' + r.cache + ')';
    }));
    $('aiAskForm').addEventListener('submit',e=>{
        e.preventDefault(); $('aiSources').replaceChildren();
        run(e.currentTarget.querySelector('button'),$('aiAnswer'),async session=>{
            const r = await api('/api/ai/ask','POST',{question:$('aiQuestion').value});
            if(session===token) {
                for(const source of r.sources){
                    const item=document.createElement('li');
                    item.textContent='№'+source.id+' — '+source.subject;
                    $('aiSources').append(item);
                }
            }
            return r.text + ' (' + r.cache + ')';
        });
    });
    $('aiRoomForm').addEventListener('submit',e=>{
        e.preventDefault();
        run(e.currentTarget.querySelector('button'),$('aiJob'),async session=>{
            let r = await api('/api/rooms/' + Number($('aiRoom').value) + '/ai/summary','POST',{});
            for(let i=0;i<120;i++){
                if(session!==token) return '';
                $('aiJob').textContent='Задача №'+r.id+': '+r.status;
                if(r.status==='done')return 'Резюме расписания №'+r.id+':\n'+r.result;
                if(r.status==='failed')throw new Error(r.error);
                await new Promise(resolve=>setTimeout(resolve,1000)); r=await api('/api/ai/jobs/'+Number(r.id));
            }
            return 'Резюме пока в очереди; проверьте, запущен ли worker.';
        });
    });
    function updateRooms(){
        $('aiRoom').replaceChildren();
        for(const room of rooms){
            const option=document.createElement('option');option.value=room.id;option.textContent=room.name;
            $('aiRoom').append(option);
        }
        if(token&&currentUser?.role==='admin')api('/api/ai/status').then(r=>$('aiMode').textContent='Режим: '+r.mode+'; модель: '+r.model).catch(()=>{});
    }
    document.addEventListener('ai-rooms',updateRooms);
    document.addEventListener('search-reset',()=>{
        $('aiOutput').textContent='Выберите бронирование.';$('aiAnswer').textContent='';$('aiSources').replaceChildren();$('aiDescription').textContent='';$('aiJob').textContent='';$('aiQuestion').value='';
    });
    updateRooms();
})();
