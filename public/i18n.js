/** Original phrase keys keep packs readable. Missing phrases fall back to English. */
let pack={code:'en',direction:'ltr',messages:{}},catalog={default:'en',enabled:['en'],items:[]};
const escape=value=>String(value).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
export const locale=()=>pack.code;
export const t=(key,...values)=>String(pack.messages[key]??key).replace(/\{(\d+)\}/g,(whole,index)=>index<values.length?String(values[index]):whole);
export function msg(parts,...values){const key=parts.reduce((s,p,i)=>s+(i?`{${i-1}}`:'')+p,'');return t(key,...values);}
export function htmlText(source){
  // Only source-template text and accessible labels are translated. Dynamic/user values
  // are inserted after this pass; translations never become executable HTML.
  return source.split(/(<[^>]*>)/g).map(part=>{
    if(part.startsWith('<'))return part.replace(/(aria-label|placeholder|title)="([^"]*)"/g,(all,name,key)=>pack.messages[key]!==undefined?`${name}="${escape(pack.messages[key])}"`:all);
    const key=part.trim().replace(/&amp;/g,'&').replace(/&nbsp;/g,' ');if(!key||pack.messages[key]===undefined)return part;
    return part.slice(0,part.search(/\S/))+escape(pack.messages[key])+part.slice(part.trimEnd().length);
  }).join('');
}
export function html(parts,...values){
  const source=parts.reduce((s,p,i)=>s+(i?`\uE000${i-1}\uE001`:'')+p,'');
  const marked=source.replace(/\uE000(\d+)\uE001/g,'{$1}');
  return htmlText(marked).replace(/\{(\d+)\}/g,(whole,index)=>index<values.length?String(values[index]??''):whole);
}
export async function initialise(session,api){
  const info=session.settings.languages;catalog=info||catalog;
  let preferred='';try{preferred=localStorage.getItem('concourse-language')||'';}catch{}
  const code=info?.enabled.includes(preferred)?preferred:session.settings.language||'en';
  const next=session.installed?await api(`/api/languages/${encodeURIComponent(code)}`):{code:'en',direction:'ltr',messages:{}};
  pack=next;document.documentElement.lang=pack.code;document.documentElement.dir=pack.direction;
  const skip=document.querySelector('.skip');if(skip)skip.textContent=t('Skip to content');
}
export function selector(){return `<label class="language-switch"><span>${escape(t('Language'))}</span><select data-language aria-label="${escape(t('Language'))}">${catalog.items.map(item=>`<option value="${escape(item.code)}" ${item.code===pack.code?'selected':''}>${escape(item.name)}</option>`).join('')}</select></label>`;}
export function choose(code,base=''){
  if(!catalog.enabled.includes(code))return;try{localStorage.setItem('concourse-language',code);}catch{}
  document.cookie=`concourse_language=${encodeURIComponent(code)}; Path=${base||'/'}; Max-Age=31536000; SameSite=Lax${location.protocol==='https:'?'; Secure':''}`;
}
