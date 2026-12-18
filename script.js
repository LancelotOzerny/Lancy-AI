'use strict';
const API = './api';
const DEFAULT_MODEL = 'qwen2.5-coder:7b';
const KEY = 'lancy-ollama-chat-v1';
const $ = id => document.getElementById(id);
let history = [], controller = null, connected = false, started = 0, clock = null;
const chat = $('chat'), messages = $('messages'), prompt = $('prompt'), modelSelect = $('models');
try
{
    const data = JSON.parse(localStorage.getItem(KEY) || '{}');
    if (Array.isArray(data.messages)) history = data.messages.filter(m=>['user','assistant'].includes(m.role)&&typeof m.content==='string');
    if(typeof data.model==='string')
    {
        modelSelect.options[0].value = data.model;
        modelSelect.options[0].textContent = data.model;
    }
}
 catch
{
}
function save()
{
    try
    {
        localStorage.setItem(workspaceHistoryKey(),JSON.stringify({model:modelSelect.value,messages:history}));
    }
    catch
    {
    }
}
function bottom(force=false)
{
    if(force||chat.scrollHeight-chat.scrollTop-chat.clientHeight<140) chat.scrollTop=chat.scrollHeight
}
function setStatus(text,busy=false)
{
    $('statusText').textContent=text;
    $('status').classList.toggle('chat-status--busy',busy)
}
function setConnected(ok,text)
{
    connected=ok;
    $('connection').className='chat-connection '+(ok?'chat-connection--ok':'chat-connection--fail');
    $('connectionText').textContent=text;
    $('retry').hidden=ok;
    $('send').disabled=!ok||!!controller||workspaceBlocked()
    lockPlan(workspaceGeneration||workspaceWorking);
}
async function checkConnection()
{
    $('connectionText').textContent='Подключение…';
    $('retry').disabled=true;
    try
    {
        const response=await fetch(API + '/tags.php',{signal:AbortSignal.timeout(6000)});
        if(!response.ok)throw Error('HTTP '+response.status);
        const json=await response.json();
        const names=(json.models||[]).map(x=>x.name||x.model).filter(Boolean);
        if(!names.length)throw Error('Нет моделей');
        let chosen=names.includes(modelSelect.value)?modelSelect.value:names.includes(DEFAULT_MODEL)?DEFAULT_MODEL:names[0];
        modelSelect.replaceChildren(...names.map(name=>new Option(name,name)));
        modelSelect.value=chosen;
        setConnected(true,'Ollama подключён');
        setStatus('Готов к работе');
    }
    catch(e)
    {
        setConnected(false,'Нет соединения');
        setStatus('Проверь, что PHP API и Ollama запущены.');
    }
    finally
    {
        $('retry').disabled=false
    }
}
function appendLink(target,url,label)
{
    let parsed;
    try
    {
        parsed=new URL(url);
    }
    catch
    {
        return false;
    }
    if(!['http:','https:'].includes(parsed.protocol))return false;

    const link=document.createElement('a');
    link.className='chat-message__link';
    link.href=parsed.href;
    link.target='_blank';
    link.rel='noopener noreferrer';
    link.textContent=label;
    target.append(link);
    return true;
}
function appendInline(target,text,format=true)
{
    const links=/\[[^\]\n]+\]\(https?:\/\/[^\s<>"')]+\)|https?:\/\/[^\s<>"'\x60\[\]{}]+/;
    const markup=/\x60[^\x60\n]+\x60|\*\*[^*\n]+\*\*/;
    const re=new RegExp(format?markup.source+'|'+links.source:links.source,'gi');
    let last=0;
    for(const match of text.matchAll(re))
    {
        target.append(document.createTextNode(text.slice(last,match.index)));
        const value=match[0];
        const markdown=value.match(/^\[([^\]\n]+)\]\((https?:\/\/[^\s<>"')]+)\)$/i);
        if(markdown)
        {
            if(!appendLink(target,markdown[2],markdown[1]))target.append(document.createTextNode(value));
        }
        else if(/^https?:\/\//i.test(value))
        {
            const url=value.replace(/[.,;:!?*)]+$/u,'');
            if(appendLink(target,url,url))target.append(document.createTextNode(value.slice(url.length)));
            else target.append(document.createTextNode(value));
        }
        else
        {
            const bold=value.startsWith('**');
            const el=document.createElement(bold?'strong':'code');
            if(bold)appendInline(el,value.slice(2,-2));
            else
            {
                el.className='chat-code-inline';
                el.textContent=value.slice(1,-1);
            }
            target.append(el);
        }
        last=match.index+value.length;
    }
    target.append(document.createTextNode(text.slice(last)));
}
function highlight(code,target)
{
    const pattern=/(\/\*[\s\S]*?\*\/|\/\/[^\n]*|#[^\n]*|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|\b(?:class|public|private|protected|function|return|namespace|use|extends|implements|static|new|const|let|var|if|else|foreach|for|while|throw|try|catch|true|false|null|def|import|from|async|await|echo|declare|final|SELECT|FROM|WHERE|INSERT|UPDATE|DELETE)\b|\b\d+(?:\.\d+)?\b)/g;
    let last=0;
    for(const m of code.matchAll(pattern))
    {
        target.append(document.createTextNode(code.slice(last,m.index)));
        const e=document.createElement('span');
        e.className=/^(\/\/|\/\*|#)/.test(m[0])?'chat-code__comment':/^['"]/.test(m[0])?'chat-code__string':/^\d/.test(m[0])?'chat-code__number':'chat-code__keyword';
        e.textContent=m[0];
        target.append(e);
        last=m.index+m[0].length;
    }
    target.append(document.createTextNode(code.slice(last)));
}
async function copyText(text,button)
{
    try
    {
        await navigator.clipboard.writeText(text);
        button.textContent='Скопировано';
        setTimeout(()=>button.textContent='Копировать',1200)
    }
    catch
    {
        button.textContent='Не удалось';
        setTimeout(()=>button.textContent='Копировать',1500)
    }
}
function renderContent(target,text,final=false)
{
    target.replaceChildren();
    const parts=text.split('```');
    parts.forEach((part,i)=>{
    if(i%2===0){appendInline(target,part);return;}
    const newline=part.indexOf('\n');let language=newline>=0?part.slice(0,newline).trim():'',code=newline>=0?part.slice(newline+1):part;
    if(language&&!/^[\w#+.-]{1,24}$/.test(language)){code=part;language='';}
    const box=document.createElement('div');box.className='chat-code';const top=document.createElement('div');top.className='chat-code__header';const label=document.createElement('span');label.textContent=language||'Код';
    const btn=document.createElement('button');btn.className='chat-code__copy';btn.type='button';btn.textContent='Копировать';btn.onclick=()=>copyText(code,btn);top.append(label,btn);
    const pre=document.createElement('pre');if(final)highlight(code,pre);else pre.textContent=code;box.append(top,pre);target.append(box);
    });
}
function addMessage(message)
{
    $('empty').hidden=true;
    const el=document.createElement('article');
    el.className='chat-message chat-message--'+message.role;
    if(message.role==='assistant')
    {
        const avatar=document.createElement('div');
        avatar.className='chat-message__avatar';
        avatar.textContent='AI';
        el.append(avatar);
    }
    const body=document.createElement('div');
    body.className='chat-message__body';
    const role=document.createElement('div');
    role.className='chat-message__role';
    role.textContent=message.role==='user'?'Вы':'Lancy AI';
    const thinking=document.createElement('details');
    thinking.className='chat-message__thinking';
    thinking.hidden=true;
    const summary=document.createElement('summary');
    summary.textContent='Рассуждение модели';
    const thought=document.createElement('div');
    thinking.append(summary,thought);
    const content=document.createElement('div');
    content.className='chat-message__content';
    const meta=document.createElement('div');
    meta.className='chat-message__meta';
    body.append(role,thinking,content,meta);
    el.append(body);
    messages.append(el);
    if(message.role==='user')appendInline(content,message.content,false);
    else renderContent(content,message.content,true);
    if(message.thinking)
    {
        thinking.hidden=false;
        thought.textContent=message.thinking;
    }
    if(message.meta)meta.textContent=message.meta;
    return {
        content,
        meta,
        thinking,
        thought
    };
}
history.forEach(addMessage);
bottom(true);
function lock(active)
{
    $('clear').disabled=active;
    modelSelect.disabled=active;
    $('send').hidden=active;
    $('stop').hidden=!active;
    $('send').disabled=!connected||active||workspaceBlocked();
    lockWorkspace(active);
}
function tick()
{
    const s=Math.floor((performance.now()-started)/1000);
    $('timeText').textContent=Math.floor(s/60)+':'+String(s%60).padStart(2,'0')
}
function metrics(x)
{
    const tokens=x.eval_count||0;
    const rate=x.eval_duration>0?(tokens/(x.eval_duration/1e9)).toFixed(1):null;
    const seconds=x.total_duration>0?(x.total_duration/1e9).toFixed(1):((performance.now()-started)/1000).toFixed(1);
    return [rate&&rate+' ток/с',tokens&&tokens+' токенов',seconds+' с',x.done_reason==='length'?'Достигнут лимит ответа':''].filter(Boolean).join(' · ')
}
async function sendMessage(options={})
{
    const text=options.text??prompt.value.trim();
    if(!text||controller||!connected||workspaceBlocked())return;
    const user=
    {
        role:'user',content:text
    };
    history.push(user);
    addMessage(user);
    save();
    prompt.value='';
    resize();
    bottom(true);
    const response=
    {
        role:'assistant',content:'',thinking:''
    };
    const view=addMessage(response);
    view.content.textContent='Ожидание первого токена…';
    view.content.classList.add('chat-message__content--pending');
    controller=new AbortController();
    lock(true);
    started=performance.now();
    tick();
    clock=setInterval(tick,250);
    setStatus('Обработка запроса…',true);
    bottom(true);
    let done=false, stats=null, persistResponse=false, proposed=null, proposedPlan=null;
    try
    {
        const endpoint=selectedWorkspace ? '/agent.php' : '/chat.php';
        const payload={
            model:modelSelect.value,
            messages:options.mode==='step'||options.mode==='plan'
                ?[{role:'user',content:options.requestText??text}]
                :history.map(({role,content})=>({role,content})),
            web:'auto',
            workspace:selectedWorkspace,
            mode:options.mode||'chat',
            step:options.step,
            skill:options.skill||selectedSkill(),
            blueprint:options.blueprint
        };
        const res=await fetch(API+endpoint,{
            method:'POST',
            headers:{'Content-Type':'application/json'},
            body:JSON.stringify(payload),
            signal:controller.signal
        });
        if(!res.ok)
        {
            let detail=await res.text();
            try
            {
                detail=JSON.parse(detail).error||detail
            }
            catch
            {
            }
            throw Error('HTTP '+res.status+' — '+detail)
        }
        if(!res.body)throw Error('Потоковый ответ недоступен');
        const reader=res.body.getReader(),decoder=new TextDecoder();
        let buffer='';
        function consume(line)
        {
            if(!line.trim())return;
            const x=JSON.parse(line);
            if(x.error)throw Error(x.error);
            if(x.proposal)proposed=x.proposal;
            if(x.plan)proposedPlan=x.plan;
            if (typeof x.status === 'string') setStatus(x.status, true);
            const stick=chat.scrollHeight-chat.scrollTop-chat.clientHeight<140;
            if(x.message?.thinking)
            {
                response.thinking+=x.message.thinking;
                view.thinking.hidden=false;
                view.thought.textContent=response.thinking;
                setStatus('Модель формирует рассуждение…',true);
            }
            if(x.message?.content)
            {
                response.content+=x.message.content;
                view.content.classList.remove('chat-message__content--pending');
                renderContent(view.content,response.content);
                setStatus('Генерация ответа…',true);
            }
            if(x.done)
            {
                done=true;
                stats=x;
            }
            if(stick)bottom(true);
        }
        while(true)
        {
            const
            {
                value,done:end
            }
            =await reader.read();
            if(end)break;
            buffer+=decoder.decode(value,{stream:true});
            const lines=buffer.split('\n');
            buffer=lines.pop();
            for(const line of lines)consume(line)
        }
        buffer+=decoder.decode();
        if(buffer.trim())consume(buffer);
        if(!done)throw Error('Соединение прервалось до завершения генерации');
        persistResponse=true;
        response.meta=metrics(stats);
        setStatus('Ответ завершён');
        if(!response.content)
        {
            view.content.textContent='Модель вернула пустой ответ.';
            persistResponse=false;
        }
    }
    catch(e)
    {
        if(e.name==='AbortError'||controller.signal.aborted)
        {
            response.meta='Генерация остановлена';
            setStatus('Остановлено');
            if(!response.content)view.content.textContent='Ответ остановлен до первого токена.';
            persistResponse=!!response.content;
        }
        else
        {
            response.meta='Ошибка: '+e.message;
            view.meta.classList.add('chat-message__meta--error');
            setStatus('Ошибка запроса');
            if(!response.content)view.content.textContent='Не удалось получить ответ.';
            persistResponse=!!response.content;
        }
    }
    finally
    {
        const stick=chat.scrollHeight-chat.scrollTop-chat.clientHeight<140;
        clearInterval(clock);
        tick();
        view.content.classList.remove('chat-message__content--pending');
        if(response.content)renderContent(view.content,response.content,true);
        view.meta.textContent=response.meta||'';
        if(persistResponse)
        {
            history.push(response);
            save();
        }
        controller=null;
        if(done&&persistResponse&&options.mode==='plan'&&proposedPlan)acceptPlan(proposedPlan);
        if(done&&persistResponse&&proposed)showWorkspaceProposal(proposed,options.index??null);
        lock(false);
        if(stick)bottom(true);
        prompt.focus();
    }
}
function resize()
{
    prompt.style.height='auto';
    prompt.style.height=Math.min(prompt.scrollHeight,180)+'px'
}
prompt.addEventListener('input',resize);
prompt.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();sendMessage()}});
$('form').addEventListener('submit',e=>{e.preventDefault();sendMessage()});
$('stop').onclick=()=>controller?.abort();
$('retry').onclick=checkConnection;
$('clear').onclick=()=>
{
    if(controller||workspaceBlocked())return;
    if(history.length&&!confirm('Очистить текущий диалог?'))return;
    history=[];
    messages.querySelectorAll('.chat-message').forEach(e=>e.remove());
    $('empty').hidden=false;
    save();
    $('timeText').textContent='';
    setStatus(connected?'Готов к работе':'Нет соединения');
    prompt.focus()
};
modelSelect.addEventListener('change',save);
checkConnection();
initWorkspaces();
