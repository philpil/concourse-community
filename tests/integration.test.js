import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync,rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createApp } from '../src/app.js';
import { backup } from 'node:sqlite';
import { markdown } from '../public/ui.js';

const password='correct-horse-battery-staple';
async function start(databasePath=':memory:',options={}) {
  const app=createApp({databasePath,...options});
  await new Promise(resolve=>app.server.listen(0,'127.0.0.1',resolve));
  const base=`http://127.0.0.1:${app.server.address().port}`;
  const client=()=>{
    let cookie='',csrf='';
    const request=async(path,method='GET',body,headers={})=>{
      const res=await fetch(base+path,{method,headers:{Cookie:cookie,...(method!=='GET'?{'Content-Type':'application/json','X-CSRF-Token':csrf}:{}),...headers},...(body===undefined?{}:{body:JSON.stringify(body)})});
      if(res.headers.get('set-cookie'))cookie=res.headers.get('set-cookie').split(';')[0];
      const type=res.headers.get('content-type');
      const data=type?.startsWith('application/json')?await res.json():await res.text();
      if(data.csrf)csrf=data.csrf;
      return {status:res.status,data,headers:res.headers};
    };
    return {request,init:()=>request('/api/session'),csrf:()=>csrf,stream:()=>fetch(base+'/api/events/stream',{headers:{Cookie:cookie},signal:AbortSignal.timeout(4000)})};
  };
  return {...app,client,base};
}
async function setup(c,samples=false) {await c.init();const result=await c.request('/api/setup','POST',{name:'Test Community',username:'Owner',email:'owner@example.invalid',password,samples});assert.equal(result.status,200);return result.data.user;}
async function register(c,name) {await c.init();const r=await c.request('/api/auth/register','POST',{username:name,email:`${name}@example.invalid`,password});assert.equal(r.status,200);return r.data.user;}

test('real HTTP community workflows and access boundaries',async t=>{
  const app=await start();t.after(()=>app.close());const owner=app.client();await setup(owner,true);
  const a=app.client(),b=app.client(),guest=app.client();const alice=await register(a,'Alice'),bob=await register(b,'Bob');await guest.init();
  let topicId,postId,privateTopic,assetId;
  await t.test('installation is one-time and guest access is read-only',async()=>{
    assert.equal((await owner.request('/api/setup','POST',{})).status,409);
    const forums=await guest.request('/api/forums');assert.equal(forums.status,200);assert.equal(forums.data.categories.flatMap(c=>c.forums).length,6);
    assert.equal((await guest.request('/api/topics','POST',{})).status,401);
    assert.equal((await a.request('/api/admin/overview')).status,403);
    assert.equal((await a.request('/api/topics','POST',{forum_id:7,title:'Private staff intrusion',body:'This must fail.'})).status,403);
  });
  await t.test('CSRF and origin protections reject forged writes',async()=>{
    assert.equal((await a.request('/api/me','PATCH',{bio:'bad'},{'X-CSRF-Token':'wrong'})).status,403);
    assert.equal((await a.request('/api/me','PATCH',{bio:'bad'},{Origin:'https://attacker.invalid'})).status,403);
    assert.equal((await a.request('/api/me','PATCH',{bio:'Frontend developer',location:'Somewhere'})).status,200);
  });
  await t.test('topics, replies, polls, reactions, follows and bookmarks persist',async()=>{
    const created=await a.request('/api/topics','POST',{forum_id:2,title:'An original test topic',body:'Hello **world**.',tags:['Testing'],poll:{question:'Choose one',options:['First','Second']}});assert.equal(created.status,200);topicId=created.data.id;
    let topic=await b.request(`/api/topics/${topicId}`);assert.equal(topic.data.tags[0],'testing');assert.equal(topic.data.posts.length,1);
    const poll=topic.data.poll;
    assert.equal((await b.request(`/api/polls/${poll.id}/vote`,'POST',{option_id:poll.options[0].id})).status,200);
    await b.request(`/api/polls/${poll.id}/vote`,'POST',{option_id:poll.options[1].id});
    topic=await b.request(`/api/topics/${topicId}`);assert.equal(topic.data.poll.options.reduce((n,o)=>n+o.votes,0),1);
    const reply=await b.request(`/api/topics/${topicId}/posts`,'POST',{body:'A useful reply @Alice'});assert.equal(reply.status,200);postId=reply.data.id;
    assert.equal((await a.request(`/api/posts/${postId}/react`,'POST',{kind:'insightful'})).status,200);
    assert.equal((await b.request(`/api/posts/${postId}/react`,'POST',{kind:'like'})).status,400);
    await b.request(`/api/topics/${topicId}/follow`,'POST',{});await b.request(`/api/topics/${topicId}/bookmark`,'POST',{});
    assert.ok((await b.request('/api/topics?filter=bookmarks')).data.items.some(t=>t.id===topicId));
    assert.ok((await a.request('/api/notifications')).data.unread>0);
    assert.equal((await a.request(`/api/posts/${postId}`,'PATCH',{body:'Cannot edit someone else.'})).status,403);
    assert.equal((await b.request(`/api/posts/${postId}`,'PATCH',{body:'An edited useful reply.'})).status,200);
  });
  await t.test('authenticated live notification events arrive without private content',async()=>{
    const stream=await a.stream();assert.equal(stream.status,200);
    const reader=stream.body.getReader();
    try {
      const initial=new TextDecoder().decode((await reader.read()).value);assert.match(initial,/event: ready/);
      await b.request(`/api/topics/${topicId}/posts`,'POST',{body:'A second reply to notify the author.'});
      const event=new TextDecoder().decode((await reader.read()).value);assert.match(event,/event: notification/);assert.ok(!event.includes('second reply'));
    } finally {await reader.cancel();}
    assert.equal((await guest.request('/api/events/stream')).status,401);
  });
  await t.test('private topics and attachments are absent from all discovery routes',async()=>{
    const uploaded=await owner.request('/api/assets','POST',{name:'secret.txt',base64:Buffer.from('Restricted document').toString('base64')});assetId=uploaded.data.id;
    privateTopic=(await owner.request('/api/topics','POST',{forum_id:7,title:'HiddenStaffSearchToken',body:'PrivateInternalBodyToken',attachments:[assetId]})).data.id;
    assert.equal((await guest.request(`/api/topics/${privateTopic}`)).status,404);
    assert.equal((await a.request('/api/search?q=PrivateInternalBodyToken')).data.total,0);
    assert.equal((await guest.request(`/api/assets/${assetId}`)).status,404);
    assert.equal((await owner.request(`/api/assets/${assetId}`)).status,200);
    assert.ok(!(await guest.request('/api/members/1')).data.topics.some(t=>t.id===privateTopic));
    assert.equal((await a.request('/api/assets','POST',{name:'attack.html',base64:Buffer.from('<script>alert(1)</script>').toString('base64')})).status,400);
  });
  await t.test('moderation hides and restores content without exposing it in search',async()=>{
    await b.request(`/api/posts/${postId}/report`,'POST',{reason:'Please review this example report.'});
    const reports=(await owner.request('/api/moderation')).data.reports;assert.ok(reports.some(r=>r.post_id===postId));
    await owner.request(`/api/moderation/topics/${topicId}`,'POST',{action:'hide'});
    assert.equal((await guest.request(`/api/topics/${topicId}`)).status,404);
    assert.equal((await guest.request('/api/search?q=An original test topic')).data.total,0);
    await owner.request(`/api/moderation/topics/${topicId}`,'POST',{action:'hide'});
    await owner.request(`/api/moderation/topics/${topicId}`,'POST',{action:'lock'});
    assert.equal((await b.request(`/api/topics/${topicId}/posts`,'POST',{body:'Cannot reply to locked topic.'})).status,403);
    await owner.request(`/api/moderation/topics/${topicId}`,'POST',{action:'lock'});
    await owner.request(`/api/moderation/reports/${reports[0].id}`,'POST',{status:'resolved'});
  });
  await t.test('accepted answers must belong to the correct question',async()=>{
    const qa=(await a.request('/api/topics','POST',{forum_id:5,title:'Can this be answered?',body:'A question for the test.'})).data.id;
    const answer=(await b.request(`/api/topics/${qa}/posts`,'POST',{body:'This is the answer.'})).data.id;
    assert.equal((await a.request(`/api/topics/${qa}/solution`,'POST',{post_id:postId})).status,400);
    assert.equal((await a.request(`/api/topics/${qa}/solution`,'POST',{post_id:answer})).status,200);
    assert.equal((await guest.request(`/api/topics/${qa}`)).data.solution_post_id,answer);
  });
  await t.test('private conversations are restricted to participants, including against admins',async()=>{
    const result=await a.request('/api/messages','POST',{recipients:[bob.id],title:'Private hello',body:'Only participants can see this.'});const id=result.data.id;
    assert.equal(result.status,200);assert.equal((await b.request(`/api/messages/${id}`)).status,200);
    assert.equal((await owner.request(`/api/messages/${id}`)).status,404);
    assert.equal((await guest.request(`/api/messages/${id}`)).status,401);
    await b.request(`/api/messages/${id}`,'POST',{body:'A private reply.'});assert.equal((await a.request(`/api/messages/${id}`)).data.total,2);
  });
  await t.test('closed and private clubs enforce membership boundaries',async()=>{
    const closed=(await a.request('/api/clubs','POST',{name:'Closed testers',description:'An approval based club.',visibility:'closed'})).data.id;
    await a.request(`/api/clubs/${closed}/posts`,'POST',{body:'Members only message.'});
    assert.equal((await b.request(`/api/clubs/${closed}`)).data.posts.length,0);
    assert.equal((await b.request(`/api/clubs/${closed}/join`,'POST',{})).data.status,'pending');
    assert.equal((await b.request(`/api/clubs/${closed}/posts`,'POST',{body:'Pending members cannot post.'})).status,403);
    await a.request(`/api/clubs/${closed}/members`,'POST',{user_id:bob.id,status:'member'});
    assert.equal((await b.request(`/api/clubs/${closed}`)).data.posts.length,1);
    const privateClub=(await a.request('/api/clubs','POST',{name:'Private testers',description:'A hidden private club.',visibility:'private'})).data.id;
    assert.equal((await b.request(`/api/clubs/${privateClub}`)).status,404);
    assert.ok(!(await guest.request('/api/clubs')).data.items.some(c=>c.id===privateClub));
  });
  await t.test('events support valid scheduling, RSVP updates and calendar exports',async()=>{
    const event={title:'Test gathering',body:'A community test gathering.',location:'Online',starts_at:'2027-01-01T18:00:00Z',ends_at:'2027-01-01T19:00:00Z'};
    const id=(await a.request('/api/calendar','POST',event)).data.id;
    await b.request(`/api/calendar/${id}/rsvp`,'POST',{response:'going'});await b.request(`/api/calendar/${id}/rsvp`,'POST',{response:'maybe'});
    const calendar=await b.request('/api/calendar');assert.equal(calendar.data.items.find(e=>e.id===id).my_response,'maybe');
    assert.match((await guest.request(`/api/calendar/${id}/ical`)).data,/BEGIN:VEVENT/);
    assert.equal((await b.request(`/api/calendar/${id}`,'PATCH',event)).status,403);
    assert.equal((await a.request('/api/calendar','POST',{...event,ends_at:'2026-01-01T12:00:00Z'})).status,400);
  });
  await t.test('publishing, downloads, pages and course progress use durable records',async()=>{
    assert.equal((await a.request('/api/content','POST',{kind:'article',title:'Not allowed',body:'Members cannot publish articles.'})).status,403);
    const blog=await a.request('/api/content','POST',{kind:'blog',title:'My original blog',body:'Some useful thoughts.'});assert.equal(blog.status,200);
    await b.request(`/api/content/${blog.data.id}/comments`,'POST',{body:'A comment on the blog.'});assert.equal((await guest.request(`/api/content/${blog.data.id}`)).data.total,1);
    assert.equal((await b.request(`/api/content/${blog.data.id}`,'PATCH',{title:'Hijacked post',body:'No.'})).status,403);
    const course=(await owner.request('/api/content','POST',{kind:'course',title:'A test course',body:'Learn a thing.',metadata:{lessons:[{title:'First lesson',body:'The first lesson content.'}]}})).data.id;
    await a.request(`/api/content/${course}/progress`,'POST',{lesson_index:0});assert.deepEqual((await a.request(`/api/content/${course}`)).data.progress,[0]);assert.deepEqual((await b.request(`/api/content/${course}`)).data.progress,[]);
    assert.equal((await a.request(`/api/content/${course}/progress`,'POST',{lesson_index:5})).status,400);
    await owner.request(`/api/moderation/content/${blog.data.id}`,'POST',{});assert.equal((await guest.request(`/api/content/${blog.data.id}`)).status,404);
  });
  await t.test('gallery file visibility follows publication and page blocks are constrained',async()=>{
    const png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j0uoAAAAASUVORK5CYII=';
    const file=(await a.request('/api/assets','POST',{name:'test.png',base64:png})).data;
    assert.equal((await guest.request(`/api/assets/${file.id}`)).status,404);
    const image=await a.request('/api/content','POST',{kind:'gallery',title:'Original test image',body:'A fixture image.',asset_id:file.id});assert.equal(image.status,200);
    const publicFile=await guest.request(`/api/assets/${file.id}`);assert.equal(publicFile.status,200);assert.equal(publicFile.headers.get('content-type'),'image/png');
    await owner.request(`/api/moderation/content/${image.data.id}`,'POST',{});
    assert.equal((await guest.request(`/api/assets/${file.id}`)).status,404);
    assert.equal((await owner.request('/api/content','POST',{kind:'page',title:'A safe page',body:'',metadata:{blocks:[{type:'html',text:'<script>bad()</script>'}]}})).status,400);
    assert.equal((await owner.request('/api/content','POST',{kind:'page',title:'A safe page',body:'',metadata:{blocks:[{type:'heading',text:'Hello'},{type:'callout',text:'An original page block.'}]}})).status,200);
  });
  await t.test('custom groups grant access and the last administrator cannot be removed',async()=>{
    const group=(await owner.request('/api/admin/groups','POST',{name:'VIP testers'})).data.id;
    const forums=(await owner.request('/api/admin/forums')).data;const f=forums.forums.find(f=>f.id===7);
    await owner.request('/api/admin/forums/7','PATCH',{...f,is_qa:false,permissions:[{group_id:group,can_view:true,can_create:true,can_reply:true}]});
    assert.equal((await a.request(`/api/topics/${privateTopic}`)).status,404);
    await owner.request(`/api/admin/users/${alice.id}`,'PATCH',{groups:[group]});assert.equal((await a.request(`/api/topics/${privateTopic}`)).status,200);
    assert.equal((await owner.request('/api/admin/users/1','PATCH',{role:'member'})).status,400);
    await owner.request(`/api/admin/users/${bob.id}`,'PATCH',{banned:true});assert.equal((await b.request('/api/me')).status,401);
  });
  await t.test('settings validate colours and password changes rotate sessions',async()=>{
    assert.equal((await owner.request('/api/admin/settings','PATCH',{accent:'red; background:url(https://bad.invalid)'})).status,400);
    await owner.request('/api/admin/settings','PATCH',{name:'Changed community',accent:'#405060',registration:false});
    assert.equal((await guest.init()).data.settings.name,'Changed community');
    const other=app.client();await other.init();assert.equal((await other.request('/api/auth/register','POST',{username:'Other',email:'other@example.invalid',password})).status,403);
    await other.request('/api/auth/login','POST',{identity:'Alice',password});
    assert.equal((await a.request('/api/me/password','POST',{current_password:password,password:'a-different-long-password'})).status,200);
    assert.equal((await other.request('/api/me')).status,401);
  });
});

test('data survives store restart and online backup restoration',async()=>{
  const dir=mkdtempSync(join(tmpdir(),'concourse-')),path=join(dir,'test.db');let app=await start(path);
  try {const owner=app.client();await setup(owner);await owner.request('/api/topics','POST',{forum_id:2,title:'Persistent topic',body:'This survives reopening the database.'});const saved=join(dir,'backup.db');await backup(app.store.db,saved);await app.close();app=await start(path);const guest=app.client();await guest.init();assert.ok((await guest.request('/api/topics')).data.items.some(t=>t.title==='Persistent topic'));await app.close();app=await start(saved);const restored=app.client();await restored.init();assert.ok((await restored.request('/api/topics')).data.items.some(t=>t.title==='Persistent topic'));}
  finally{await app.close();rmSync(dir,{recursive:true,force:true});}
});
test('production refuses an unsafe installation configuration',()=>{
  assert.throws(()=>createApp({production:true,databasePath:':memory:',publicUrl:'http://example.invalid',setupToken:'short'}),/Production requires/);
});
test('member Markdown cannot introduce HTML or JavaScript URLs',()=>{
  const html=markdown('<img src=x onerror=alert(1)>\n[x](javascript:alert(1))\n**safe**\n```js\n<script>evil()</script>\n```');
  assert.ok(!html.includes('<img'));assert.ok(!html.includes('<script>'));assert.ok(!html.includes('href="javascript:'));assert.ok(html.includes('<strong>safe</strong>'));assert.ok(html.includes('&lt;script&gt;'));
});
