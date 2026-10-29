import {t as tr,html as templateHTML} from './i18n.js';
import {h,avatar,dateTime} from './ui.js';
let c,timer,busy=false;
export function configure(context){c=context;document.addEventListener('submit',submit);document.addEventListener('click',click);}
export function renderBlock(key,settings){
  if(key!=='main')return '';
  return templateHTML`<section class="card shoutbox" data-shoutbox><header class="card-head"><h2>${h(settings.title||tr('Shout Box'))}</h2></header><div class="shoutbox-messages" data-shoutbox-messages aria-live="polite"><p>Loading messages…</p></div><p class="form-error" role="alert" data-shoutbox-error></p>${c.session().user?templateHTML`<form class="shoutbox-form" data-shoutbox-form><label class="field grow">Message<input name="body" required maxlength="${Number(settings.max_length)||300}" autocomplete="off" placeholder="${h(tr('Say hello to the community…'))}"></label><button class="button primary" type="submit">Send</button></form>`:templateHTML`<p class="card-body hint">Sign in to post a message.</p>`}</section>`;
}
export function renderMessages(items){return items.map(message=>templateHTML`<article class="shoutbox-message">${avatar(message.author,'sm')}<div class="grow"><a href="#/profile/${message.author_id}"><strong>${h(message.author.username)}</strong></a><small> · ${dateTime(message.created_at)}</small><p>${h(message.body)}</p></div>${message.can_delete?templateHTML`<button class="button compact ghost" type="button" data-shoutbox-remove="${h(message.id)}" aria-label="${h(tr('Remove message'))}">×</button>`:''}</article>`).join('')||templateHTML`<p class="card-body hint">No messages yet. Start the conversation.</p>`;}
async function refresh(){
  const node=document.querySelector('[data-shoutbox-messages]');if(!node||busy||document.hidden)return;busy=true;
  try{const data=await c.api('/api/plugins/shoutbox/messages');if(document.querySelector('[data-shoutbox-messages]')!==node)return;const markup=renderMessages(data.items);if(node.innerHTML!==markup){node.innerHTML=markup;node.scrollTop=node.scrollHeight;}}
  catch(error){if(document.querySelector('[data-shoutbox-messages]')===node)node.textContent=error.status===401?tr('Sign in to read Shout Box.'):error.message;}finally{busy=false;}
}
export function afterRender(){clearInterval(timer);timer=null;if(document.querySelector('[data-shoutbox]')){refresh();timer=setInterval(refresh,10000);}}
export function deactivate(){clearInterval(timer);timer=null;}
async function submit(event){const form=event.target.closest('[data-shoutbox-form]');if(!form)return;event.preventDefault();const button=form.querySelector('[type="submit"]'),error=document.querySelector('[data-shoutbox-error]');if(button.disabled)return;button.disabled=true;error.textContent='';try{await c.api('/api/plugins/shoutbox/messages','POST',{body:form.elements.body.value});form.reset();await refresh();}catch(exception){error.textContent=exception.message;}finally{button.disabled=false;}}
async function click(event){const button=event.target.closest('[data-shoutbox-remove]');if(!button)return;try{await c.api('/api/plugins/shoutbox/messages/'+button.dataset.shoutboxRemove,'DELETE',{});await refresh();}catch(error){c.toast(error.message);}}
