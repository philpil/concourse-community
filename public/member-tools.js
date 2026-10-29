import {t as tr,html as templateHTML} from './i18n.js';
import {h,badgeIcon,field,area,dateTime} from './ui.js';
let c;
export function configure(context){c=context;document.addEventListener('submit',submit);document.addEventListener('click',click);document.addEventListener('change',change);}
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
  ${badge?templateHTML`${area(tr('Description'),'description',r.description||'','maxlength="1000"')}${field(tr('Minimum public posts'),'threshold_posts',r.threshold_posts??1,'number','min="0" max="1000000" required')}${field(tr('Minimum public reputation'),'threshold_reputation',r.threshold_reputation??0,'number','min="0" max="1000000" required')}${badgeArtwork(r,icons)}${field(tr('Awarded member title (optional)'),'title',r.title||'','text','maxlength="100"')}<p class="hint">Example: one post earns a star badge and the title “New contributor”. Both thresholds must be met. Earned badges stay until the badge is deleted; later edits affect future qualification.</p>`:templateHTML`${select('Qualifying activity','metric',[['posts','Public posts'],['reputation','Public reputation']],r.metric||(item?'reputation':'posts'))}${field(tr('Minimum activity'),'points',r.points??1,'number','min="0" max="1000000" required')}<p class="hint">The highest qualifying threshold wins. A badge title wins ties; a higher-threshold member title can replace an earlier first-post title.</p>`}
  <div class="form-error" role="alert" data-error></div><div class="inline wrap"><button class="button primary" type="submit">${tr(item?'Save reward':'Create reward')}</button>${item?templateHTML`<button class="button danger" type="button" data-delete-reward="${kind}" data-id="${r.id}">Delete reward</button>`:''}</div></form>`;
}
function badgeArtwork(badge,icons){
  const custom=!!badge.icon_asset_id;
  return templateHTML`<fieldset class="badge-artwork"><legend>Badge artwork</legend>${select('Artwork type','icon_source',[['builtin','Built-in icon'],['custom','Custom image']],custom?'custom':'builtin')}<div data-badge-builtin ${custom?'hidden':''}>${select('Badge icon','icon',icons.map(name=>[name,name]),badge.icon||'star')}</div><div data-badge-custom ${custom?'':'hidden'}><input type="hidden" name="icon_asset_id" value="${h(badge.icon_asset_id||'')}"><label class="field">Upload badge image<input type="file" name="badge_image" accept="image/png,image/jpeg,image/gif,image/webp" ${custom?'':'disabled'}></label><p class="hint">PNG, JPEG, GIF or WebP, up to 2 MB. A square image of at least 128 × 128 pixels works best. Saved badge images are public. Choose Built-in icon to remove a custom image.</p></div><div class="badge-artwork-preview" data-badge-preview aria-label="${h(tr('Badge preview'))}">${badgeIcon(badge,c.base?.()||'')}</div></fieldset>`;
}
function change(event){
  const input=event.target;
  if(input.matches('[data-member-form="restriction"] [name="action"]'))input.form.elements.hours.disabled=input.value!=='temporary';
  const form=input.closest('[data-member-form="reward"][data-kind="badge"]');
  if(!form||!['icon_source','icon','badge_image'].includes(input.name))return;
  const custom=form.elements.icon_source.value==='custom',fileInput=form.elements.badge_image;
  form.querySelector('[data-badge-builtin]').hidden=custom;form.querySelector('[data-badge-custom]').hidden=!custom;fileInput.disabled=!custom;
  const file=custom&&fileInput.files[0];
  fileInput.setCustomValidity(file&&file.size>2*1024*1024?tr('Badge images must be 2 MB or smaller.'):'');
  const preview=form.querySelector('[data-badge-preview]');
  preview.innerHTML=badgeIcon({icon:form.elements.icon.value,icon_asset_id:custom?form.elements.icon_asset_id.value:null},c.base?.()||'');
  if(file&&file.size<=2*1024*1024){
    // Data images fit the forum's existing CSP; no blob or script permissions are added.
    const reader=new FileReader();
    reader.onload=()=>{
      if(fileInput.files[0]!==file||form.elements.icon_source.value!=='custom')return;
      const img=document.createElement('img');img.className='badge-image';img.alt='';img.src=reader.result;preview.replaceChildren(img);
    };
    reader.readAsDataURL(file);
  }
}
/** Prepare one reward, uploading artwork only when the custom-image option is selected. */
export async function rewardInput(data,form){
  const payload={...data};
  if(form.dataset.kind==='badge'){
    payload.icon_asset_id=null;
    if(data.icon_source==='custom'){
      const file=form.elements.badge_image.files[0];
      if(file){
        if(file.size>2*1024*1024)throw new Error(tr('Badge images must be 2 MB or smaller.'));
        const bytes=new Uint8Array(await file.arrayBuffer());let binary='';
        for(let i=0;i<bytes.length;i+=8192)binary+=String.fromCharCode(...bytes.subarray(i,i+8192));
        const asset=await c.api('/api/assets','POST',{name:file.name,base64:btoa(binary)});payload.icon_asset_id=asset.id;
        // Retain this upload if reward validation fails, so retrying does not upload twice.
        form.elements.icon_asset_id.value=String(asset.id);form.elements.badge_image.value='';
      }else{
        const id=Number(data.icon_asset_id);
        if(!Number.isSafeInteger(id)||id<1)throw new Error(tr('Choose a badge image to upload.'));
        payload.icon_asset_id=id;
      }
    }
  }
  delete payload.badge_image;delete payload.icon_source;
  for(const key of ['points','threshold_posts','threshold_reputation'])if(key in payload)payload[key]=Number(payload[key]);
  return payload;
}
async function submit(event){
  const form=event.target.closest('[data-member-form]');if(!form)return;event.preventDefault();
  const data=Object.fromEntries(new FormData(form)),error=form.querySelector('[data-error]'),button=form.querySelector('[type=submit]');error.textContent='';button.disabled=true;
  try{
    if(form.dataset.memberForm==='restriction')await c.api(`/api/admin/users/${form.dataset.id}/restriction`,'POST',{...data,hours:Number(data.hours)});
    else{const payload=await rewardInput(data,form),kind=form.dataset.kind,id=form.dataset.id;await c.api(id?`/api/admin/rewards/${kind}/${id}`:'/api/admin/rewards',id?'PATCH':'POST',{...payload,kind});}
    c.toast(tr('Changes saved.'));await c.render();
  }catch(exception){error.textContent=exception.message;}finally{button.disabled=false;}
}
async function click(event){
  const button=event.target.closest('[data-delete-reward]');if(!button)return;
  if(!confirm(tr('Delete this reward? Its associated badges will be removed from members.')))return;
  try{await c.api(`/api/admin/rewards/${button.dataset.deleteReward}/${button.dataset.id}`,'DELETE',{});c.toast(tr('Reward deleted.'));c.render();}catch(error){c.toast(error.message);}
}
