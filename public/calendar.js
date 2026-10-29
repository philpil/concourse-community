import {locale,t as tr,html as templateHTML} from './i18n.js';
import {h,icon,dateTime} from './ui.js';

const views=['month','week','day','list'];
export const dateKey=date=>`${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
export function calendarState(query='',today=new Date()){
  const params=new URLSearchParams(query),key=params.get('date')||'',parts=key.split('-').map(Number);
  const candidate=/^\d{4}-\d{2}-\d{2}$/.test(key)?new Date(parts[0],parts[1]-1,parts[2],12):null;
  const date=candidate&&dateKey(candidate)===key?candidate:new Date(today.getFullYear(),today.getMonth(),today.getDate(),12);
  return {view:views.includes(params.get('view'))?params.get('view'):'month',date,event:params.get('event'),occurrence:params.get('occurrence')};
}
const shift=(date,days)=>new Date(date.getFullYear(),date.getMonth(),date.getDate()+days,12);
const midnight=date=>new Date(date.getFullYear(),date.getMonth(),date.getDate());
export function calendarRange(state){
  let start=state.date,count=1;
  if(state.view==='month'){start=new Date(start.getFullYear(),start.getMonth(),1,12);start=shift(start,-((start.getDay()+6)%7));count=42;}
  if(state.view==='week'){start=shift(start,-((start.getDay()+6)%7));count=7;}
  if(state.view==='list'){start=new Date(start.getFullYear(),start.getMonth(),1,12);count=new Date(start.getFullYear(),start.getMonth()+1,0).getDate();}
  return {from:midnight(start).toISOString(),to:midnight(shift(start,count)).toISOString(),days:Array.from({length:count},(_,i)=>shift(start,i))};
}
export function calendarRoute(state,changes={}){
  const next={...state,...changes},params=new URLSearchParams({view:next.view,date:dateKey(next.date)});
  if(next.event){params.set('event',next.event);if(next.occurrence)params.set('occurrence',next.occurrence);}
  return '/events?'+params;
}
export function calendarStep(state,direction){
  const date=['month','list'].includes(state.view)?new Date(state.date.getFullYear(),state.date.getMonth()+direction,1,12):shift(state.date,direction*(state.view==='week'?7:1));
  return calendarRoute(state,{date,event:null,occurrence:null});
}
const format=(date,options)=>{try{return new Intl.DateTimeFormat(locale(),options).format(date);}catch{return new Intl.DateTimeFormat('en',options).format(date);}};
export const eventsOnDay=(items,date)=>{const start=midnight(date),end=midnight(shift(date,1));return items.filter(e=>new Date(e.starts_at)<end&&new Date(e.ends_at)>start);};
export function calendarPage(data,state,eventCard){
  const range=calendarRange(state),today=dateKey(new Date()),items=data.occurrences||[];
  const title=['month','list'].includes(state.view)?format(state.date,{month:'long',year:'numeric'}):state.view==='day'?format(state.date,{weekday:'long',day:'numeric',month:'long',year:'numeric'}):format(range.days[0],{day:'numeric',month:'short',year:'numeric'})+' – '+format(range.days[6],{day:'numeric',month:'short',year:'numeric'});
  const select=templateHTML`<label class="calendar-view-label">Calendar view<select data-calendar-view>${views.map(view=>templateHTML`<option value="${view}" ${view===state.view?'selected':''}>${h(tr(({month:'Month',week:'Week',day:'Day',list:'List'})[view]))}</option>`).join('')}</select></label>`;
  const toolbar=templateHTML`<div class="calendar-toolbar"><div class="inline wrap"><a class="button" href="#${calendarStep(state,-1)}" aria-label="${h(tr('Previous period'))}">←</a><a class="button" href="#${calendarRoute(state,{date:new Date(),event:null,occurrence:null})}">Today</a><a class="button" href="#${calendarStep(state,1)}" aria-label="${h(tr('Next period'))}">→</a></div><h2>${h(title)}</h2>${select}</div>`;
  const eventLink=e=>calendarRoute(state,{event:String(e.id),occurrence:e.starts_at});
  const mini=(e,date)=>templateHTML`<a class="calendar-event" href="#${eventLink(e)}"><small>${h(new Date(e.starts_at)<midnight(date)?tr('Continues'):format(new Date(e.starts_at),{hour:'2-digit',minute:'2-digit'}))}</small><span>${h(e.title)}</span>${e.recurrence!=='none'?templateHTML`<span class="calendar-repeat" aria-label="${h(tr('Repeating event'))}">↻</span>`:''}</a>`;
  let body;
  if(['month','week'].includes(state.view)){
    const days=range.days,rows=state.view==='month'?6:1;
    body=templateHTML`<div class="calendar-scroll"><table class="calendar-table ${state.view}" aria-label="${h(title)}"><thead><tr>${days.slice(0,7).map(day=>templateHTML`<th scope="col">${h(format(day,{weekday:'short'}))}</th>`).join('')}</tr></thead><tbody>${Array.from({length:rows},(_,row)=>templateHTML`<tr>${days.slice(row*7,row*7+7).map(day=>{const events=eventsOnDay(items,day),key=dateKey(day),limit=state.view==='month'?3:events.length;return templateHTML`<td class="${day.getMonth()!==state.date.getMonth()?'outside-month':''} ${key===today?'calendar-today':''}"><a class="calendar-day-number" href="#${calendarRoute(state,{view:'day',date:day,event:null,occurrence:null})}" aria-label="${h(format(day,{weekday:'long',day:'numeric',month:'long',year:'numeric'}))}"><time datetime="${key}">${day.getDate()}</time></a>${events.slice(0,limit).map(e=>mini(e,day)).join('')}${events.length>limit?templateHTML`<a class="calendar-more" href="#${calendarRoute(state,{view:'day',date:day,event:null,occurrence:null})}">${events.length-limit} ${h(tr('more events'))}</a>`:''}</td>`;}).join('')}</tr>`).join('')}</tbody></table></div>`;
  }else{
    body=range.days.map(day=>{const events=eventsOnDay(items,day);if(!events.length)return '';return templateHTML`<section class="calendar-agenda"><h3>${h(format(day,{weekday:'long',day:'numeric',month:'long'}))}</h3>${events.map(e=>eventCard(e)).join('')}</section>`;}).join('')||templateHTML`<div class="empty">${icon('calendar')}<h3>No events in this period</h3><p>Choose another date or create an event.</p></div>`;
  }
  const selected=state.event?items.find(e=>String(e.id)===state.event&&(!state.occurrence||e.starts_at===state.occurrence)):null;
  return templateHTML`<section class="card community-calendar">${toolbar}<p class="calendar-timezone hint">Times are shown in your device timezone. Weeks start on Monday.</p>${body}</section>${selected?templateHTML`<section class="calendar-selection" aria-label="${h(tr('Selected event'))}"><div class="inline"><h2>Selected event</h2><a class="button compact right" href="#${calendarRoute(state,{event:null,occurrence:null})}">Close event details</a></div>${eventCard(selected)}</section>`:''}`;
}
