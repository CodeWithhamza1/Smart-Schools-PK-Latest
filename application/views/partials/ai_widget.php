<link rel="stylesheet" href="<?php echo base_url(); ?>backend/custom/ai-widget.css?v=1">

<button class="ss-ai-launcher" id="ssAiLauncher" type="button" aria-label="Open School AI Assistant">
  <span class="ss-ai-launcher-glow"></span>
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/></svg>
  <span class="ss-ai-launcher-tip">Ask School AI</span>
</button>

<section class="ss-ai-widget" id="ssAiWidget" role="dialog" aria-label="School AI Assistant" aria-hidden="true">
  <header class="ss-ai-header">
    <div class="ss-ai-brand">
      <span class="ss-ai-orb" aria-hidden="true"></span>
      <div><h3>School AI</h3><p><span class="ss-ai-dot"></span> Online · Powered by Groq</p></div>
    </div>
    <div class="ss-ai-actions">
      <button class="ss-ai-icon ss-ai-open-history" type="button" title="Chat history" aria-label="Chat history"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/></svg></button>
      <button class="ss-ai-icon ss-ai-start" type="button" title="New chat" aria-label="New chat"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg></button>
      <button class="ss-ai-icon ss-ai-expand" type="button" title="Expand" aria-label="Expand"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg></button>
      <button class="ss-ai-icon ss-ai-close" id="ssAiCloseWidget" type="button" title="Close" aria-label="Close School AI Assistant"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
    </div>
  </header>

  <div class="ss-ai-body">
    <div class="ss-ai-chat" aria-live="polite"></div>
    <button class="ss-ai-jump" type="button" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7 7 7-7"/></svg> Latest</button>
    <div class="ss-ai-scrim"></div>
    <aside class="ss-ai-drawer" aria-label="Chat history">
      <div class="ss-ai-drawer-head"><span>Chat history</span><button class="ss-ai-icon ss-ai-drawer-close" type="button" aria-label="Close history"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
      <button class="ss-ai-new" type="button"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg> New chat</button>
      <div class="ss-ai-sessions"></div>
      <div class="ss-ai-drawer-foot">
        <div class="ss-ai-kb"><span class="ss-ai-kb-text">Knowledge base: loading…</span><button class="ss-ai-kb-refresh" type="button" title="Re-read the app's menus, pages, code and database">Refresh</button></div>
        Chats are private to you and are deleted automatically after 48 hours. Teach me with “Remember that …”.
      </div>
    </aside>
  </div>

  <form class="ss-ai-composer" autocomplete="off">
    <div class="ss-ai-field">
      <textarea rows="1" maxlength="500" placeholder="Ask anything about your school…" aria-label="Message"></textarea>
      <button class="ss-ai-send" type="submit" aria-label="Send"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>
    </div>
    <div class="ss-ai-foot"><span>AI can make mistakes. Double-check important figures.</span><span class="ss-ai-count">0 / 80</span></div>
  </form>
</section>

<script>
(function(){
  var root=document.getElementById('ssAiWidget');
  if(!root){console.error('[AI Widget] Root element #ssAiWidget was not found.');return;}
  var BASE='<?php echo rtrim(base_url(), '/').'/'; ?>', MAX_WORDS=80, STORE='ss_ai_widget_session_id';
  var launcher=document.getElementById('ssAiLauncher');
  var chat=root.querySelector('.ss-ai-chat'), input=root.querySelector('textarea'), sendBtn=root.querySelector('.ss-ai-send'), counter=root.querySelector('.ss-ai-count'), list=root.querySelector('.ss-ai-sessions'), jump=root.querySelector('.ss-ai-jump'), form=root.querySelector('.ss-ai-composer');
  var current=safeGet(STORE)||'', busy=false, lastQuestion='', booted=false, focusTimer;

  function safeGet(k){try{return localStorage.getItem(k)}catch(e){return null}}
  function safeSet(k,v){try{v===null?localStorage.removeItem(k):localStorage.setItem(k,v)}catch(e){}}
  function url(path){return (window.base_url||BASE)+path}
  function el(tag,cls,text){var n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n}
  var ICON={
    db:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg>',
    copy:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></svg>',
    check:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>',
    trash:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>'
  };

  /* ---------- open / close ---------- */
  function openWidget(){
    root.classList.add('open');root.setAttribute('aria-hidden','false');if(launcher)launcher.style.display='none';
    if(!booted){booted=true;if(current){loadHistory(current,true)}else{showWelcome()}loadSessions();loadKnowledge()}
    autosize();
    clearTimeout(focusTimer);focusTimer=setTimeout(function(){autosize();if(root.classList.contains('open'))input.focus()},220);
  }
  function closeWidget(){clearTimeout(focusTimer);root.classList.remove('open','drawer-open');root.setAttribute('aria-hidden','true');if(launcher){launcher.style.display='flex';launcher.focus()}}
  launcher.addEventListener('click',openWidget);
  root.querySelector('.ss-ai-close').addEventListener('click',closeWidget);
  root.querySelector('.ss-ai-expand').addEventListener('click',function(){root.classList.toggle('is-wide')});
  root.querySelector('.ss-ai-open-history').addEventListener('click',function(){loadSessions();root.classList.add('drawer-open')});
  root.querySelector('.ss-ai-drawer-close').addEventListener('click',function(){root.classList.remove('drawer-open')});
  root.querySelector('.ss-ai-scrim').addEventListener('click',function(){root.classList.remove('drawer-open')});
  root.querySelector('.ss-ai-start').addEventListener('click',startChat);
  root.querySelector('.ss-ai-new').addEventListener('click',function(){startChat();root.classList.remove('drawer-open')});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&root.classList.contains('open')){if(root.classList.contains('drawer-open'))root.classList.remove('drawer-open');else closeWidget()}});

  /* ---------- rich text (DOM only, never innerHTML for model output) ---------- */
  function inline(parent,text){
    var re=/(\*\*[^*]+\*\*|`[^`]+`|PKR\s?-?[\d,]+(?:\.\d+)?)/g,last=0,m,n;
    while((m=re.exec(text))){
      if(m.index>last)parent.appendChild(document.createTextNode(text.slice(last,m.index)));
      var t=m[0];
      if(t.charAt(0)==='*')n=el('strong','',t.slice(2,-2));else if(t.charAt(0)==='`')n=el('code','',t.slice(1,-1));else n=el('span','ss-ai-money',t);
      parent.appendChild(n);last=m.index+t.length;
    }
    if(last<text.length)parent.appendChild(document.createTextNode(text.slice(last)));
  }
  function cells(line){return line.trim().replace(/^\|/,'').replace(/\|$/,'').split('|').map(function(c){return c.trim()})}
  function rich(container,text){
    var lines=String(text||'').replace(/\r/g,'').split('\n'),i=0,list=null,listType='',block=0;
    function push(node){node.style.setProperty('--i',block++);container.appendChild(node)}
    while(i<lines.length){
      var t=lines[i].trim();
      if(!t){list=null;i++;continue}
      if(t.charAt(0)==='|'&&t.indexOf('|',1)>0){
        var rows=[];while(i<lines.length&&lines[i].trim().charAt(0)==='|'){rows.push(lines[i].trim());i++}
        var data=rows.filter(function(r){return !(/^\|?[\s:|-]+\|?$/.test(r)&&r.indexOf('-')>-1)});
        var hasHead=rows.length>1&&/^\|?[\s:|-]*-{2,}[\s:|-]*\|?$/.test(rows[1]);
        var wrap=el('div','ss-ai-table-wrap'),tb=el('table');
        data.forEach(function(r,idx){var tr=el('tr');cells(r).forEach(function(c){var cell=el(hasHead&&idx===0?'th':'td');inline(cell,c);tr.appendChild(cell)});tb.appendChild(tr)});
        wrap.appendChild(tb);list=null;push(wrap);continue;
      }
      var h=t.match(/^#{1,6}\s+(.*)/);
      if(h){list=null;var hd=el('div','ss-ai-h');inline(hd,h[1]);push(hd);i++;continue}
      var b=t.match(/^[-•*]\s+(.*)/),o=t.match(/^\d+[.)]\s+(.*)/);
      if(b||o){
        var type=b?'ul':'ol';
        if(!list||listType!==type){list=el(type);listType=type;push(list)}
        var li=el('li');inline(li,(b||o)[1]);list.appendChild(li);i++;continue;
      }
      list=null;var p=el('p');inline(p,t);push(p);i++;
    }
  }

  /* ---------- message builders ---------- */
  function atBottom(){return chat.scrollHeight-chat.scrollTop-chat.clientHeight<90}
  function toBottom(force){if(force||atBottom())chat.scrollTop=chat.scrollHeight;updateJump()}
  function updateJump(){jump.hidden=atBottom()}
  chat.addEventListener('scroll',updateJump);
  jump.addEventListener('click',function(){chat.scrollTop=chat.scrollHeight});

  function clock(value){var d=value?new Date(String(value).replace(' ','T')):new Date();if(isNaN(d))d=new Date();return d.toLocaleTimeString([], {hour:'numeric',minute:'2-digit'})}
  function sourceLabel(tool){
    return String(tool||'').split(',').map(function(s){s=s.trim();if(!s)return '';
      if(s==='read_only_sql')return 'Custom query';if(s==='get_database_schema')return 'Database lookup';
      if(s==='search_knowledge'||s==='knowledge_base')return 'Knowledge base';if(s==='save_knowledge')return 'Learned something new';if(s==='forget_knowledge')return 'Forgot a fact';
      if(s.indexOf('school_report:')===0){var n=s.slice(14).replace(/_/g,' ');return n.charAt(0).toUpperCase()+n.slice(1)}
      if(s==='school_report')return 'School report';
      var n2=s.replace(/_/g,' ');return n2.charAt(0).toUpperCase()+n2.slice(1)}).filter(Boolean);
  }
  function addUser(text,time){
    var row=el('div','ss-ai-row user'),col=el('div','ss-ai-col');
    col.appendChild(el('div','ss-ai-bubble',text));
    var meta=el('div','ss-ai-meta');meta.appendChild(el('span','ss-ai-time',clock(time)));col.appendChild(meta);
    row.appendChild(col);chat.appendChild(row);toBottom(true);return row;
  }
  function addAi(text,opts){
    opts=opts||{};
    var row=el('div','ss-ai-row ai'),col=el('div','ss-ai-col');
    row.appendChild(el('span','ss-ai-orb sm'));
    var bubble=el('div','ss-ai-bubble'+(opts.animate?' ss-ai-reveal':''));rich(bubble,text);col.appendChild(bubble);
    var meta=el('div','ss-ai-meta');
    sourceLabel(opts.source).forEach(function(label){var s=el('span','ss-ai-src');s.innerHTML=ICON.db;s.appendChild(document.createTextNode(label));meta.appendChild(s)});
    if(opts.offline){var off=el('span','ss-ai-src','Direct report · AI offline');off.title='The AI service is unavailable, so this answer was read straight from the school database.';meta.appendChild(off)}
    meta.appendChild(el('span','ss-ai-time',clock(opts.time)));
    var copy=el('button','ss-ai-copy');copy.type='button';copy.innerHTML=ICON.copy+'<span>Copy</span>';
    copy.addEventListener('click',function(){copyText(text,function(){copy.innerHTML=ICON.check+'<span>Copied</span>';setTimeout(function(){copy.innerHTML=ICON.copy+'<span>Copy</span>'},1600)})});
    meta.appendChild(copy);col.appendChild(meta);row.appendChild(col);chat.appendChild(row);toBottom(true);return row;
  }
  function copyText(text,done){
    function fallback(){var t=document.createElement('textarea');t.value=text;t.style.cssText='position:fixed;opacity:0';document.body.appendChild(t);t.select();try{document.execCommand('copy')}catch(e){}document.body.removeChild(t);done()}
    if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(text).then(done,fallback);else fallback();
  }
  var errorCopy={RATE_LIMIT:'You are asking quickly. Please wait a moment before the next question.',SESSION_EXPIRED:'This chat expired, so I started a new one.',NETWORK_ERROR:'I could not reach the server. Check your connection and try again.',AUTH_REQUIRED:'Your login session has ended. Please sign in again.',INVALID_INPUT:'Please type a question first.',SERVER_ERROR:'Something went wrong on our side. Please try again in a moment.',UNKNOWN_ERROR:'Something went wrong. Please try again.'};
  function addError(code,retry,message,retryAfter){
    var row=el('div','ss-ai-row ai error'),col=el('div','ss-ai-col');
    row.appendChild(el('span','ss-ai-orb sm'));
    var text=((code==='AI_UNAVAILABLE'||code==='AI_RATE_LIMIT')&&message)?message:(errorCopy[code]||errorCopy.UNKNOWN_ERROR);
    if(code==='RATE_LIMIT'&&retryAfter){var secs=Math.ceil(retryAfter),wait=secs>=90?Math.ceil(secs/60)+' minutes':secs+' seconds';text='You have reached the question limit for now. Please try again in about '+wait+'. Questions about student counts, fees and similar totals do not count towards the limit.'}
    var bubble=el('div','ss-ai-bubble',text);
    if(retry){var b=el('button','ss-ai-retry','Try again');b.type='button';b.addEventListener('click',function(){row.remove();ask(lastQuestion,{skipEcho:true})});bubble.appendChild(document.createElement('br'));bubble.appendChild(b)}
    col.appendChild(bubble);row.appendChild(col);chat.appendChild(row);toBottom(true);
  }
  function thinking(){
    var row=el('div','ss-ai-row ai ss-ai-think'),col=el('div','ss-ai-col');
    row.appendChild(el('span','ss-ai-orb sm'));
    var bubble=el('div','ss-ai-bubble'),label=el('span','ss-ai-think-text','Thinking…'),dots=el('span','ss-ai-dots');dots.innerHTML='<i></i><i></i><i></i>';
    bubble.appendChild(label);bubble.appendChild(dots);col.appendChild(bubble);row.appendChild(col);chat.appendChild(row);toBottom(true);
    var steps=[[0,'Thinking…'],[1400,'Searching school records…'],[4200,'Crunching the numbers…'],[9000,'Writing your answer…'],[16000,'Waiting for the AI service…'],[32000,'Almost there…']],timers=steps.map(function(s){return setTimeout(function(){label.textContent=s[1]},s[0])});
    return {stop:function(){timers.forEach(clearTimeout);row.remove()}};
  }
  function showWelcome(){
    chat.innerHTML='';
    var hero=el('div','ss-ai-hero');
    hero.appendChild(el('span','ss-ai-orb lg'));
    hero.appendChild(el('h2','','Hi, how can I help?'));
    hero.appendChild(el('p','','Ask about fees, students, attendance, staff or finances and I will look it up for you.'));
    var chips=el('div','ss-ai-chips');
    ['How much fee was collected today?','Show pending fees for this month','How many students are in each class?','List all staff members','Total income and expenses this month'].forEach(function(q){
      var c=el('button','ss-ai-chip',q);c.type='button';c.addEventListener('click',function(){ask(q)});chips.appendChild(c)});
    hero.appendChild(chips);chat.appendChild(hero);updateJump();
  }

  /* ---------- composer ---------- */
  function words(v){var t=(v||'').trim();return t?t.split(/\s+/).length:0}
  // Grow with the text up to 140px. While the panel is hidden scrollHeight is 0, so never store that.
  function autosize(){
    input.style.height='auto';
    var h=input.scrollHeight;
    if(!h)return;
    input.style.height=Math.max(36,Math.min(h,140))+'px';
    input.style.overflowY=h>140?'auto':'hidden';
  }
  function syncComposer(){
    autosize();
    var n=words(input.value);counter.textContent=n+' / '+MAX_WORDS;counter.classList.toggle('limit',n>=MAX_WORDS);
    sendBtn.disabled=busy||!input.value.trim()||n>MAX_WORDS;
  }
  input.addEventListener('input',syncComposer);
  input.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();form.requestSubmit?form.requestSubmit():form.dispatchEvent(new Event('submit',{cancelable:true}))}});
  form.addEventListener('submit',function(e){e.preventDefault();ask(input.value)});
  syncComposer();

  /* ---------- server calls ---------- */
  function post(path,payload){
    return fetch(url(path),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload),credentials:'same-origin'})
      .then(function(r){return r.text().then(function(t){var j;try{j=JSON.parse(t)}catch(e){j={error:true,error_code:(r.status===401||r.status===403)?'AUTH_REQUIRED':'SERVER_ERROR'}}j.http_status=r.status;return j})});
  }
  function ask(q,opts){
    opts=opts||{};q=(q||'').trim();
    if(busy||!q)return;
    if(words(q)>MAX_WORDS){addError('INVALID_INPUT');return}
    lastQuestion=q;
    var hero=chat.querySelector('.ss-ai-hero');if(hero)chat.innerHTML='';
    if(!opts.skipEcho){input.value='';syncComposer();addUser(q)}
    busy=true;syncComposer();var t=thinking();
    post('ai_widget/ask',{session_id:current,message:q}).then(function(j){
      t.stop();
      if(j.error){
        if(j.error_code==='SESSION_EXPIRED'&&!opts.retried){current='';safeSet(STORE,null);busy=false;return ask(q,{skipEcho:true,retried:true})}
        addError(j.error_code,j.error_code==='SERVER_ERROR'||j.error_code==='NETWORK_ERROR',j.message,j.retry_after);return;
      }
      current=j.session_id;safeSet(STORE,current);
      addAi(j.reply,{animate:true,source:j.tool_used,offline:!!j.ai_offline});loadSessions();
    }).catch(function(){t.stop();addError('NETWORK_ERROR',true)}).then(function(){busy=false;syncComposer();input.focus()});
  }

  function startChat(){current='';safeSet(STORE,null);showWelcome();root.classList.remove('drawer-open');loadSessions();input.focus()}
  function loadHistory(id,silent){
    fetch(url('ai_widget/history/'+encodeURIComponent(id)),{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){
      if(j.error){current='';safeSet(STORE,null);showWelcome();if(!silent)addError('SESSION_EXPIRED');return}
      current=id;safeSet(STORE,id);chat.innerHTML='';
      if(!j.messages.length){showWelcome();return}
      j.messages.forEach(function(m){if(m.role==='user')addUser(m.content,m.created_at);else addAi(m.content,{source:m.tool_used,time:m.created_at})});
      toBottom(true);root.classList.remove('drawer-open');loadSessions();
    }).catch(function(){showWelcome();if(!silent)addError('NETWORK_ERROR')});
  }
  /* ---------- knowledge base status ---------- */
  var kbText=root.querySelector('.ss-ai-kb-text'),kbBtn=root.querySelector('.ss-ai-kb-refresh');
  function showKnowledge(k){
    if(!k){kbText.textContent='Knowledge base: unavailable';return}
    var learned=(k.by_source&&((k.by_source.admin||0)+(k.by_source.learned_query||0)))||0;
    kbText.textContent='Knowledge base: '+(k.total||0)+' entries'+(learned?' · '+learned+' learned':'');
    kbText.title=k.built_at?'Last indexed '+k.built_at:'';
  }
  // Opening the widget also refreshes a stale index on the server, so questions never wait for it.
  function loadKnowledge(){fetch(url('ai_widget/knowledge_stats'),{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){showKnowledge(j.error?null:j.knowledge)}).catch(function(){showKnowledge(null)})}
  kbBtn.addEventListener('click',function(){
    kbBtn.disabled=true;kbText.textContent='Re-reading the app…';
    post('ai_widget/rebuild_knowledge',{}).then(function(j){showKnowledge(j.error?null:j.knowledge);if(j.error)kbText.textContent=j.message||'Refresh failed'}).catch(function(){showKnowledge(null)}).then(function(){kbBtn.disabled=false});
  });

  function dayGroup(value){
    var d=new Date(String(value).replace(' ','T'));if(isNaN(d))return 'Earlier';
    var now=new Date(),start=new Date(now.getFullYear(),now.getMonth(),now.getDate()),diff=(start-new Date(d.getFullYear(),d.getMonth(),d.getDate()))/864e5;
    return diff<=0?'Today':(diff===1?'Yesterday':'Earlier');
  }
  function loadSessions(){
    fetch(url('ai_widget/sessions'),{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){
      if(j.error)return;list.innerHTML='';
      if(!j.sessions.length){list.appendChild(el('div','ss-ai-empty','No chats yet. Ask your first question!'));return}
      var group='';
      j.sessions.forEach(function(s){
        var g=dayGroup(s.updated_at);if(g!==group){group=g;list.appendChild(el('div','ss-ai-group',g))}
        var row=el('div','ss-ai-session'+(s.session_id===current?' active':'')),pick=el('button','ss-ai-session-pick',s.title||'New chat');pick.type='button';pick.title=s.title||'';
        pick.addEventListener('click',function(){loadHistory(s.session_id)});
        var del=el('button','ss-ai-session-del');del.type='button';del.setAttribute('aria-label','Delete chat');del.innerHTML=ICON.trash;var armed=false,timer;
        del.addEventListener('click',function(e){
          e.stopPropagation();
          if(!armed){armed=true;del.classList.add('confirm');del.innerHTML=ICON.trash+'<span>Delete?</span>';timer=setTimeout(function(){armed=false;del.classList.remove('confirm');del.innerHTML=ICON.trash},2600);return}
          clearTimeout(timer);
          post('ai_widget/delete_session/'+encodeURIComponent(s.session_id),{}).then(function(){if(s.session_id===current)startChat();else loadSessions()});
        });
        row.appendChild(pick);row.appendChild(del);list.appendChild(row);
      });
    }).catch(function(){});
  }
})();
</script>
