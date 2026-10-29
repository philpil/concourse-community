import {locale,t as tr} from './i18n.js';
/** Escape all untrusted text before constructing markup. Raw member HTML is never supported. */
export const h = value => String(value ?? '').replace(/[&<>"']/g,c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' })[c]);
const paths = {
  star:'m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z',
  heart:'M20 4a5 5 0 0 0-8 2 5 5 0 0 0-8-2c-4 4 0 9 8 16 8-7 12-12 8-16Z',
  chat:'M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l-2 2V11.5a9.5 9.5 0 1 1 19 0Z M7 10h9 M7 14h6',
  grid:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
  search:'M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15Z M16 16l5 5',
  plus:'M12 5v14 M5 12h14', arrow:'m9 5 7 7-7 7',down:'m6 9 6 6 6-6',
  bell:'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9 M9 21h6',
  mail:'M3 5h18v14H3z M3 5l9 8 9-8', people:'M16 21v-3a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v3 M9 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 3a4 4 0 0 1 0 8 M22 21v-3a4 4 0 0 0-3-4',
  clock:'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z M12 6v6l4 2',
  bookmark:'M5 3h14v19l-7-5-7 5z',check:'m5 12 4 4L20 5',spark:'m12 2 3 7 7 3-7 3-3 7-3-7-7-3 7-3z',
  wave:'M3 8c3-4 6 4 9 0s6 4 9 0 M3 14c3-4 6 4 9 0s6 4 9 0 M3 20c3-4 6 4 9 0s6 4 9 0',
  help:'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z M9 8a3 3 0 1 1 5 2c-2 1-2 2-2 3 M12 17h.01',
  bulb:'M9 21h6 M9 17h6c0-4 4-4 4-9a7 7 0 0 0-14 0c0 5 4 5 4 9Z',
  shield:'m12 2 9 4v6c0 6-9 10-9 10S3 18 3 12V6z M8 11l3 3 5-6',
  calendar:'M3 5h18v16H3z M7 2v6 M17 2v6 M3 11h18',
  file:'M5 2h9l5 5v15H5z M14 2v6h5 M8 12h8 M8 16h5',
  image:'M3 3h18v18H3z m0 14 5-5 4 4 3-3 6 6 M15 7h.01',
  book:'M3 3h7l2 2 2-2h7v17h-7l-2 2-2-2H3z M12 5v17',
  trophy:'M7 2h10v7a5 5 0 0 1-10 0z M7 4H2v4a5 5 0 0 0 5 5 M17 4h5v4a5 5 0 0 1-5 5 M12 14v7 M8 22h8',
  settings:'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z M9 2h6l1 4 4 1 2 5-3 3 1 4-5 3-3-3-4 1-3-5 3-3-1-4z',
  moon:'M21 13A9 9 0 0 1 11 3 9 9 0 1 0 21 13Z',
  pin:'m8 3 10 0-2 7 4 4H4l4-4z M12 14v8',lock:'M5 10h14v12H5z M8 10V6a4 4 0 0 1 8 0v4',
  eye:'M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12Z M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8',
  flag:'M4 22V3c5-4 10 4 16 0v11c-6 4-11-4-16 0',
  edit:'m3 17 14-14 4 4L7 21H3z M14 6l4 4',
  download:'M12 2v13 m-5-5 5 5 5-5 M3 15v6h18v-6',
  location:'M20 9c0 6-8 13-8 13S4 15 4 9a8 8 0 1 1 16 0Z M12 6a3 3 0 1 0 0 6 3 3 0 0 0 0-6',
  logout:'M9 3H3v18h6 M9 12h13 m-5-5 5 5-5 5',close:'m6 6 12 12 M6 18 18 6',
};
export const icon = (name,cls = '') => `<svg class="icon ${h(cls)}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${paths[name] || paths.chat}"/></svg>`;
/** Badge artwork always uses a local validated asset ID; labels sit beside it. */
export function badgeIcon(badge,base='') {
  const id=Number(badge.icon_asset_id);
  return Number.isSafeInteger(id)&&id>0?`<img class="badge-image" src="${h(base)}/api/assets/${id}" alt="" width="24" height="24" loading="lazy">`:icon(badge.icon||'star');
}
export const initials = name => String(name || '?').split(/[ _-]/).filter(Boolean).slice(0,2).map(s => s[0]).join('').toUpperCase();
export const avatarInk=color=>(parseInt(color.slice(1,3),16)*299+parseInt(color.slice(3,5),16)*587+parseInt(color.slice(5,7),16)*114)/1000>150?'#17242b':'#ffffff';
export const avatarStyle=color=>/^#[a-f0-9]{6}$/i.test(color||'')?`--avatar:${color};--avatar-ink:${avatarInk(color)}`:'';
export const avatar = (u,size = '') => `<span class="avatar ${h(size)}" style="${avatarStyle(u?.avatar_color)}" aria-hidden="true">${Number.isSafeInteger(Number(u?.avatar_id))&&Number(u?.avatar_id)>0?`<img src="${h(typeof document!=='undefined'?(document.querySelector('meta[name="base-path"]')?.content||''):'')}/api/assets/${Number(u.avatar_id)}" alt="">`:h(initials(u?.username))}</span>`;
/** Fixed block names and application-rendered fragments keep the layout free of custom HTML. */
export function homeLayout(theme,fragments){
  const blocks=(theme.home_blocks||[]).filter(b=>b.visible&&Object.hasOwn(fragments,b.id)&&(b.id!=='welcome'||theme.hero));
  const render=region=>blocks.filter(b=>b.region===region).map(b=>`<div class="home-block" data-home-block="${h(b.id)}">${fragments[b.id]}</div>`).join('');
  const main=render('main'),side=render('side');
  return `<div class="home-layout ${main&&side?'columns':'home-single'}">${main?`<div class="home-column" data-home-region="main">${main}</div>`:''}${side?`<aside class="home-column home-side" data-home-region="side">${side}</aside>`:''}</div>`;
}
export function relative(date) {
  const elapsed=Math.max(0,Date.now()-new Date(date).getTime());
  if(elapsed<60000)return tr('Just now');
  const [amount,unit]=elapsed<3600000?[Math.floor(elapsed/60000),'minute']:elapsed<86400000?[Math.floor(elapsed/3600000),'hour']:elapsed<604800000?[Math.floor(elapsed/86400000),'day']:[Math.floor(elapsed/604800000),'week'];
  try{return new Intl.RelativeTimeFormat(locale(),{numeric:'auto'}).format(-amount,unit);}catch{return new Intl.RelativeTimeFormat('en').format(-amount,unit);}
}
const safeLocale=()=>{try{new Intl.NumberFormat(locale());return locale();}catch{return 'en';}};
export const dateTime = date => new Date(date).toLocaleString(safeLocale(),{day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
export const count = n => new Intl.NumberFormat(safeLocale(),{notation:n>9999?'compact':'standard',maximumFractionDigits:1}).format(n||0);
export const empty = (title,body,action = '') => `<div class="empty">${icon('chat')}<h3>${h(title)}</h3><p>${h(body)}</p>${action}</div>`;
export const button = (label,action,cls = '',attrs = '') => `<button class="button ${cls}" data-action="${h(action)}" ${attrs}>${label}</button>`;
export const field = (label,name,value = '',type = 'text',extra = '') => `<label class="field">${h(label)}<input type="${type}" name="${name}" value="${h(value)}" ${extra}></label>`;
export const area = (label,name,value = '',extra = '') => `<label class="field">${h(label)}<textarea name="${name}" ${extra}>${h(value)}</textarea></label>`;

/** Deliberately small Markdown subset: escaped text, code, emphasis, safe HTTPS links and lists. */
export function markdown(value) {
  const code = [];
  let escaped = h(value).replace(/```[^\n]*\n([\s\S]*?)```/g,(_,v) => `\u0000${code.push(`<pre><code>${v}</code></pre>`)-1}\u0000`);
  const inline = s => s.replace(/`([^`\n]+)`/g,'<code>$1</code>').replace(/\*\*([^*\n]+)\*\*/g,'<strong>$1</strong>').replace(/\*([^*\n]+)\*/g,'<em>$1</em>').replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s<>"'()]+)\)/g,'<a href="$2" target="_blank" rel="noopener noreferrer nofollow">$1</a>');
  return escaped.split('\n').map(line => {
    if (/^\u0000\d+\u0000$/.test(line)) return code[Number(line.slice(1,-1))];
    if (/^### /.test(line)) return `<h4>${inline(line.slice(4))}</h4>`;
    if (/^##? /.test(line)) return `<h3>${inline(line.replace(/^##? /,''))}</h3>`;
    if (/^[-*] /.test(line)) return `<p class="list-line">• ${inline(line.slice(2))}</p>`;
    if (/^&gt; /.test(line)) return `<blockquote>${inline(line.slice(5))}</blockquote>`;
    return line.trim() ? `<p>${inline(line)}</p>` : '<div class="paragraph-gap"></div>';
  }).join('');
}
