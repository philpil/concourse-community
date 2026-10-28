import {t as tr,html as templateHTML} from './i18n.js';
import {h,icon,field,area,dateTime} from './ui.js';
let c;
export function configure(context){c=context;document.addEventListener('submit',submit);document.addEventListener('click',click);document.addEventListener('change',event=>{if(event.target.matches('[data-member-form="restriction"] [name="action"]'))event.target.form.elements.hours.disabled=event.target.value!=='temporary';});}
export const routeMatch=path=>path==='/admin/rewards'||/^\/admin\/member\/\d+$/.test(path);
const select=(label,name,options,value)=>templateHTML`<label class="field">${h(tr(label))}<select name="${name}">${options.map(([key,label])=>templateHTML`<option value="${h(key)}" ${String(key)===String(value)?'selected':''}>${h(tr(label))}</option>`).join('')}</select></label>`;
const status=r=>!r?tr('Active'):r.permanent?tr('Permanently blocked'):tr('Blocked until')+' '+dateTime(r.until);
export async function page(path){
  if(path.startsWith('/admin/member/')){
    const id=path.split('/').pop(),d=await c.api(`/api/admin/users/${id}/control`);
    return templateHTML`<nav class="breadcrumb"><a href="#/admin/users">Members</a><span>${h(d.member.username)}</span></nav><h1>Member controls: ${h(d.member.username)}</h1><p class="pill ${d.restriction?'warn':'green'}">${h(status(d.restriction))}</p>${d.restriction?templateHTML`<div class="notice"><strong>Member-facing reason</strong><p>${h(d.restriction.reason)}</p></div>`:''}
    ${d.can_restrict?templateHTML`<form class="card card-body member-control-form" data-member-form="restriction" data-id="${id}"><h2>Block or unblock this account</h2>${select('Action','action',[['temporary','Temporary block'],['permanent','Permanent block'],['lift','Lift account block']],d.restriction?'lift':'temporary')}${field(tr('Temporary block duration (hours)'),'hours',24,'number','min="1" max="8760" required')}<p class="hint">24 hours = one day; 168 hours = seven days. Duration applies only to temporary blocks. Temporary blocks expire automatically.</p>${area(tr('Reason shown to the member'),'reason','','required minlength="5" maxlength="2000"')}<p class="hint">Blocks immediately sign the member out and revoke API tokens. The reason and expiry are shown after they verify their login details. Lifting a block requires signing in again.</p><div class="form-error" role="alert" data-error></div><button class="button primary" type="submit">Apply account action</button></form>`:templateHTML`<p class="notice">This account is protected. The owner cannot be blocked; only the owner can block another administrator.</p>`}
    <section class="card card-body"><h2>Block history</h2>${d.history.map(entry=>templateHTML`<article class="audit"><strong>${h(entry.detail.kind==='lift'?tr('Block lifted'):entry.detail.kind==='permanent'?tr('Permanent block'):tr('Temporary block'))}</strong><p>${h(entry.detail.reason)}</p><small>${h(entry.moderator||'System')} · ${dateTime(entry.created_at)}${entry.detail.until?' · Until '+dateTime(entry.detail.until):''}</small></article>`).join('')||templateHTML`<p class="hint">No block history.</p>`}</section>`;
  }
  const d=await c.api('/api/admin/rewards');
  return templateHTML`<nav class="tabs"><a href="#/admin/users">Members</a><a href="#/admin/rewards" class="active">Rewards & badges</a><a href="#/admin/appearance/branding">Logo & branding</a><a href="#/admin/achievements">Group promotions</a></nav><h1>Rewards, titles & badges</h1><p>Reward members automatically for approved public contributions. Titles and icons appear under their names on discussion posts and on profiles.</p><div class="reward-grid"><section><h2>Member titles</h2>${rewardForm('rank',null,d.icons)}${d.ranks.map(rank=>rewardForm('rank',rank,d.icons)).join('')}</section><section><h2>Achievement badges</h2>${rewardForm('badge',null,d.icons)}${d.badges.map(badge=>rewardForm('badge',badge,d.icons)).join('')}</section></div>`;
}
function rewardForm(kind,item,icons){
  const badge=kind==='badge',r=item||{};
  return templateHTML`<form class="card card-body reward-form" data-member-form="reward" data-kind="${kind}" ${item?`data-id="${r.id}"`:''}><h3>${item?h(r.name):tr(badge?'Create badge':'Create title')}</h3>${field(tr('Name'),'name',r.name||'','text','required maxlength="100"')}
  ${badge?templateHTML`${area(tr('Description'),'description',r.description||'','maxlength="1000"')}${field(tr('Minimum public posts'),'threshold_posts',r.threshold_posts??1,'number','min="0" max="1000000" required')}${field(tr('Minimum public reputation'),'threshold_reputation',r.threshold_reputation??0,'number','min="0" max="1000000" required')}${select('Badge icon','icon',icons.map(name=>[name,name]),r.icon||'star')}${field(tr('Awarded member title (optional)'),'title',r.title||'','text','maxlength="100"')}<p class="hint">Example: one post earns a star badge and the title “New contributor”. Both thresholds must be met. Earned badges stay until the badge is deleted; later edits affect future qualification.</p>`:templateHTML`${select('Qualifying activity','metric',[['posts','Public posts'],['reputation','Public reputation']],r.metric||(item?'reputation':'posts'))}${field(tr('Minimum activity'),'points',r.points??1,'number','min="0" max="1000000" required')}<p class="hint">The highest qualifying threshold wins. A badge title wins ties; a higher-threshold member title can replace an earlier first-post title.</p>`}
  <div class="form-error" role="alert" data-error></div><div class="inline wrap"><button class="button primary" type="submit">${tr(item?'Save reward':'Create reward')}</button>${item?templateHTML`<button class="button danger" type="button" data-delete-reward="${kind}" data-id="${r.id}">Delete reward</button>`:''}</div></form>`;
}
async function submit(event){
  const form=event.target.closest('[data-member-form]');if(!form)return;event.preventDefault();
  const data=Object.fromEntries(new FormData(form)),error=form.querySelector('[data-error]'),button=form.querySelector('[type=submit]');error.textContent='';button.disabled=true;
  try{
    if(form.dataset.memberForm==='restriction')await c.api(`/api/admin/users/${form.dataset.id}/restriction`,'POST',{...data,hours:Number(data.hours)});
    else{for(const key of ['hours','points','threshold_posts','threshold_reputation'])if(key in data)data[key]=Number(data[key]);const kind=form.dataset.kind,id=form.dataset.id;await c.api(id?`/api/admin/rewards/${kind}/${id}`:'/api/admin/rewards',id?'PATCH':'POST',{...data,kind});}
    c.toast(tr('Changes saved.'));await c.render();
  }catch(exception){error.textContent=exception.message;}finally{button.disabled=false;}
}
async function click(event){
  const button=event.target.closest('[data-delete-reward]');if(!button)return;
  if(!confirm(tr('Delete this reward? Its associated badges will be removed from members.')))return;
  try{await c.api(`/api/admin/rewards/${button.dataset.deleteReward}/${button.dataset.id}`,'DELETE',{});c.toast(tr('Reward deleted.'));c.render();}catch(error){c.toast(error.message);}
}
