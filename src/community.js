import { demand, integer, text, publicUser } from './security.js';
import { insertId, now } from './database.js';
import { pagination } from './forums.js';

export const CONTENT_KINDS = ['article','blog','gallery','download','page','course'];

/** Independent suite modules share accounts and notifications, while keeping their own access checks. */
export function registerCommunityRoutes(route,{ store:s, notify, audit }) {
  const threadFor = (c,id) => {
    const thread = s.one('SELECT * FROM threads WHERE id=?',integer(id));
    demand(thread && s.one('SELECT 1 FROM thread_members WHERE thread_id=? AND user_id=?',thread.id,c.user.id),404,'Conversation not found.');
    return thread;
  };
  route('GET','/api/messages',c => ({ items:s.all(`SELECT t.*,(SELECT body FROM messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) last_message FROM threads t JOIN thread_members m ON m.thread_id=t.id WHERE m.user_id=? ORDER BY t.updated_at DESC LIMIT 100`,c.user.id).map(t => ({ ...t,members:s.all('SELECT u.id,u.username,u.color FROM users u JOIN thread_members m ON m.user_id=u.id WHERE m.thread_id=?',t.id) })) }),'member');
  route('POST','/api/messages',c => {
    demand(Array.isArray(c.body.recipients) && c.body.recipients.length >= 1 && c.body.recipients.length <= 10,400,'Choose between 1 and 10 recipients.');
    const ids = [...new Set([...c.body.recipients.map(id => integer(id)),c.user.id])];
    for (const id of ids) demand(s.one('SELECT id FROM users WHERE id=? AND banned=0',id),400,'Recipient not found.');
    const title = text(c.body.title,'Subject',180,2), body = text(c.body.body,'Message',20000,2);
    const id = s.transaction(() => {
      const id = insertId(s.run('INSERT INTO threads(title,created_at,updated_at) VALUES(?,?,?)',title,now(),now()));
      for (const userId of ids) s.run('INSERT INTO thread_members VALUES(?,?)',id,userId);
      s.run('INSERT INTO messages(thread_id,author_id,body,created_at) VALUES(?,?,?,?)',id,c.user.id,body,now());
      return id;
    });
    for (const userId of ids) if (userId !== c.user.id) notify(userId,'You have a new private conversation.',`#/messages/${id}`);
    return { id };
  },'member');
  route('GET','/api/messages/(\\d+)',c => {
    const thread = threadFor(c,c.params[0]), p = pagination(c.url,30);
    return { ...thread,members:s.all('SELECT u.id,u.username,u.color FROM users u JOIN thread_members m ON m.user_id=u.id WHERE m.thread_id=?',thread.id),items:s.all('SELECT m.*,u.username,u.color FROM messages m JOIN users u ON u.id=m.author_id WHERE thread_id=? ORDER BY m.id LIMIT ? OFFSET ?',thread.id,p.size,p.offset),total:s.one('SELECT COUNT(*) count FROM messages WHERE thread_id=?',thread.id).count,...p };
  },'member');
  route('POST','/api/messages/(\\d+)',c => {
    const thread = threadFor(c,c.params[0]), body = text(c.body.body,'Message',20000,2);
    s.transaction(() => { s.run('INSERT INTO messages(thread_id,author_id,body,created_at) VALUES(?,?,?,?)',thread.id,c.user.id,body,now()); s.run('UPDATE threads SET updated_at=? WHERE id=?',now(),thread.id); });
    for (const member of s.all('SELECT user_id FROM thread_members WHERE thread_id=? AND user_id<>?',thread.id,c.user.id)) notify(member.user_id,'There is a new reply in a private conversation.',`#/messages/${thread.id}`);
    return { ok:true };
  },'member');

  route('GET','/api/clubs',c => ({ items:s.all(`SELECT c.*,u.username AS owner,(SELECT COUNT(*) FROM club_members WHERE club_id=c.id AND status<>'pending') member_count FROM clubs c JOIN users u ON u.id=c.owner_id WHERE c.visibility<>'private' OR ?=1 OR EXISTS (SELECT 1 FROM club_members WHERE club_id=c.id AND user_id=? AND status<>'pending') ORDER BY c.id DESC LIMIT 100`,Number(c.access.staff),c.user?.id || 0).map(club => ({ ...club,membership:c.user ? s.one('SELECT status FROM club_members WHERE club_id=? AND user_id=?',club.id,c.user.id)?.status || null : null })) }));
  route('POST','/api/clubs',c => {
    const name = text(c.body.name,'Club name',100,3), description = text(c.body.description,'Description',3000,5), visibility = c.body.visibility || 'open';
    demand(['open','closed','private'].includes(visibility),400,'Invalid club visibility.');
    const id = s.transaction(() => { const id = insertId(s.run('INSERT INTO clubs(owner_id,name,description,visibility,created_at) VALUES(?,?,?,?,?)',c.user.id,name,description,visibility,now())); s.run('INSERT INTO club_members VALUES(?,?,\'leader\')',id,c.user.id); return id; });
    return { id };
  },'member');
  route('GET','/api/clubs/(\\d+)',c => {
    const club = c.access.club(c.params[0]), p = pagination(c.url,25);
    return { ...club,posts:club.can_read ? s.all('SELECT p.*,u.username,u.color FROM club_posts p JOIN users u ON u.id=p.author_id WHERE club_id=? ORDER BY p.id DESC LIMIT ? OFFSET ?',club.id,p.size,p.offset) : [],members:s.all(`SELECT u.id,u.username,u.color,m.status FROM users u JOIN club_members m ON m.user_id=u.id WHERE club_id=? ${club.can_manage ? '' : "AND m.status<>'pending'"}`,club.id),total:club.can_read ? s.one('SELECT COUNT(*) count FROM club_posts WHERE club_id=?',club.id).count : 0,...p };
  });
  route('POST','/api/clubs/(\\d+)/join',c => {
    const club = c.access.club(c.params[0]);
    demand(club.visibility !== 'private',403,'A leader must invite you to this club.');
    demand(!club.membership,409,'You have already joined or requested membership.');
    const status = club.visibility === 'open' ? 'member' : 'pending';
    s.run('INSERT INTO club_members VALUES(?,?,?)',club.id,c.user.id,status);
    if (status === 'pending') notify(club.owner_id,'A club has a new membership request.',`#/clubs/${club.id}`);
    return { status };
  },'member');
  route('POST','/api/clubs/(\\d+)/members',c => {
    const club = c.access.club(c.params[0]);
    demand(club.can_manage,403,'Club leader access required.');
    const userId = integer(c.body.user_id);
    demand(s.one('SELECT id FROM users WHERE id=? AND banned=0',userId),404,'Member not found.');
    demand(userId !== club.owner_id,400,'The club owner must remain a leader.');
    demand(['member','leader','remove'].includes(c.body.status),400,'Invalid membership action.');
    if (c.body.status === 'remove') s.run('DELETE FROM club_members WHERE club_id=? AND user_id=?',club.id,userId);
    else s.run('INSERT INTO club_members VALUES(?,?,?) ON CONFLICT(club_id,user_id) DO UPDATE SET status=excluded.status',club.id,userId,c.body.status);
    audit(c.user,'membership','club',club.id,`${userId}: ${c.body.status}`);
    return { ok:true };
  },'member');
  route('POST','/api/clubs/(\\d+)/posts',c => {
    const club = c.access.club(c.params[0]);
    demand(['member','leader'].includes(club.membership) || club.can_manage,403,'Join the club to post.');
    s.run('INSERT INTO club_posts(club_id,author_id,body,created_at) VALUES(?,?,?,?)',club.id,c.user.id,text(c.body.body,'Club post',20000,2),now());
    return { ok:true };
  },'member');

  route('GET','/api/calendar',c => ({ items:s.all('SELECT e.*,u.username,(SELECT COUNT(*) FROM event_rsvps WHERE event_id=e.id AND response=\'going\') going,(SELECT response FROM event_rsvps WHERE event_id=e.id AND user_id=?) my_response FROM events e JOIN users u ON u.id=e.author_id ORDER BY e.starts_at LIMIT 200',c.user?.id || 0) }));
  const eventData = body => {
    const starts = new Date(body.starts_at), ends = new Date(body.ends_at);
    demand(Number.isFinite(starts.getTime()) && Number.isFinite(ends.getTime()) && ends > starts,400,'Choose a valid start and a later end date.');
    return [text(body.title,'Event title',180,3),text(body.body,'Description',20000,5),text(body.location,'Location',200,1),starts.toISOString(),ends.toISOString()];
  };
  route('POST','/api/calendar',c => ({ id:insertId(s.run('INSERT INTO events(author_id,title,body,location,starts_at,ends_at,created_at) VALUES(?,?,?,?,?,?,?)',c.user.id,...eventData(c.body),now())) }),'member');
  route('PATCH','/api/calendar/(\\d+)',c => {
    const event = s.one('SELECT * FROM events WHERE id=?',integer(c.params[0]));
    demand(event,404,'Event not found.'); demand(event.author_id === c.user.id || c.access.staff,403,'Only the organiser or staff may edit an event.');
    s.run('UPDATE events SET title=?,body=?,location=?,starts_at=?,ends_at=? WHERE id=?',...eventData(c.body),event.id);
    return { ok:true };
  },'member');
  route('POST','/api/calendar/(\\d+)/rsvp',c => {
    const id = integer(c.params[0]); demand(s.one('SELECT id FROM events WHERE id=?',id),404,'Event not found.');
    demand(['going','maybe','remove'].includes(c.body.response),400,'Invalid response.');
    if (c.body.response === 'remove') s.run('DELETE FROM event_rsvps WHERE event_id=? AND user_id=?',id,c.user.id);
    else s.run('INSERT INTO event_rsvps VALUES(?,?,?) ON CONFLICT(event_id,user_id) DO UPDATE SET response=excluded.response',id,c.user.id,c.body.response);
    return { ok:true };
  },'member');
  route('GET','/api/calendar/(\\d+)/ical',c => {
    const event = s.one('SELECT * FROM events WHERE id=?',integer(c.params[0])); demand(event,404,'Event not found.');
    const clean = str => str.replace(/\\/g,'\\\\').replace(/\r?\n/g,'\\n').replace(/[,;]/g,'\\$&');
    const date = str => str.replace(/[-:]/g,'').replace(/\.\d{3}/,'');
    c.res.writeHead(200,{ 'Content-Type':'text/calendar; charset=utf-8', 'Content-Disposition':`attachment; filename="event-${event.id}.ics"` });
    c.res.end(['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Concourse//Community//EN','BEGIN:VEVENT',`UID:${event.id}@concourse.local`,`DTSTAMP:${date(event.created_at)}`,`DTSTART:${date(event.starts_at)}`,`DTEND:${date(event.ends_at)}`,`SUMMARY:${clean(event.title)}`,`DESCRIPTION:${clean(event.body)}`,`LOCATION:${clean(event.location)}`,'END:VEVENT','END:VCALENDAR',''].join('\r\n'));
  });

  function validateContent(c,kind) {
    demand(CONTENT_KINDS.includes(kind),400,'Invalid content type.');
    const title = text(c.body.title,'Title',180,3), body = text(c.body.body ?? '','Content',80000,0);
    const raw = c.body.metadata || {}, meta = {};
    if (kind === 'download') { meta.version = text(raw.version || '1.0.0','Version',40); meta.changelog = text(raw.changelog || '','Changelog',10000,0); }
    if (kind === 'course') {
      demand(Array.isArray(raw.lessons) && raw.lessons.length >= 1 && raw.lessons.length <= 40,400,'A course needs 1–40 lessons.');
      meta.lessons = raw.lessons.map(l => ({ title:text(l.title,'Lesson title',150),body:text(l.body,'Lesson content',12000,2) }));
    }
    if (kind === 'page') {
      demand(Array.isArray(raw.blocks) && raw.blocks.length <= 30,400,'Pages support up to 30 blocks.');
      meta.blocks = raw.blocks.map(b => { demand(['heading','text','callout'].includes(b.type),400,'Invalid block type.'); return { type:b.type,text:text(b.text,'Block text',12000) }; });
    }
    let assetId = c.body.asset_id ? integer(c.body.asset_id) : null;
    if (['gallery','download'].includes(kind)) demand(assetId,400,'Upload a file first.');
    if (assetId) {
      const asset = s.one('SELECT * FROM assets WHERE id=?',assetId);
      demand(asset && (asset.owner_id === c.user.id || c.access.staff),403,'You cannot use this file.');
      if (kind === 'gallery') demand(asset.mime.startsWith('image/'),400,'Gallery items need an image.');
    }
    return [title,body,JSON.stringify(meta),assetId];
  }
  const contentFor = (c,id) => {
    const item = s.one('SELECT d.*,u.username,u.color,a.name AS filename,a.size AS filesize FROM content d JOIN users u ON u.id=d.author_id LEFT JOIN assets a ON a.id=d.asset_id WHERE d.id=?',integer(id));
    demand(item && (item.published || c.access.staff || item.author_id === c.user?.id),404,'Content not found.');
    return { ...item,metadata:JSON.parse(item.metadata) };
  };
  route('GET','/api/content',c => {
    const kind = c.url.searchParams.get('kind') || 'article'; demand(CONTENT_KINDS.includes(kind),400,'Invalid content type.');
    const p = pagination(c.url,18);
    return { items:s.all('SELECT d.*,u.username,u.color,a.name AS filename,a.size AS filesize FROM content d JOIN users u ON u.id=d.author_id LEFT JOIN assets a ON a.id=d.asset_id WHERE d.kind=? AND (d.published=1 OR ?=1) ORDER BY d.id DESC LIMIT ? OFFSET ?',kind,Number(c.access.staff),p.size,p.offset).map(d => ({ ...d,metadata:JSON.parse(d.metadata) })),total:s.one('SELECT COUNT(*) count FROM content WHERE kind=? AND (published=1 OR ?=1)',kind,Number(c.access.staff)).count,...p };
  });
  route('POST','/api/content',c => {
    const kind = c.body.kind;
    demand(!['article','page','course'].includes(kind) || c.access.staff,403,'Staff publish articles, pages and courses.');
    const values = validateContent(c,kind);
    return { id:insertId(s.run('INSERT INTO content(author_id,kind,title,body,metadata,asset_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',c.user.id,kind,...values,now(),now())) };
  },'member');
  route('GET','/api/content/(\\d+)',c => {
    const item = contentFor(c,c.params[0]), p = pagination(c.url,25);
    return { ...item,comments:s.all('SELECT m.*,u.username,u.color FROM content_comments m JOIN users u ON u.id=m.author_id WHERE content_id=? ORDER BY m.id LIMIT ? OFFSET ?',item.id,p.size,p.offset),total:s.one('SELECT COUNT(*) count FROM content_comments WHERE content_id=?',item.id).count,...p,
      progress:c.user && item.kind === 'course' ? s.all('SELECT lesson_index FROM course_progress WHERE content_id=? AND user_id=?',item.id,c.user.id).map(l => l.lesson_index) : [],can_edit:Boolean(c.user && (item.author_id === c.user.id || c.access.staff)) };
  });
  route('PATCH','/api/content/(\\d+)',c => {
    const item = contentFor(c,c.params[0]); demand(item.author_id === c.user.id || c.access.staff,403,'You cannot edit this item.');
    const values = validateContent(c,item.kind);
    s.run('UPDATE content SET title=?,body=?,metadata=?,asset_id=?,updated_at=? WHERE id=?',...values,now(),item.id);
    audit(c.user,'edit','content',item.id);
    return { ok:true };
  },'member');
  route('POST','/api/content/(\\d+)/comments',c => {
    const item = contentFor(c,c.params[0]); demand(item.published,403,'Comments are closed on unpublished content.');
    s.run('INSERT INTO content_comments(content_id,author_id,body,created_at) VALUES(?,?,?,?)',item.id,c.user.id,text(c.body.body,'Comment',10000,2),now());
    if (item.author_id !== c.user.id) notify(item.author_id,'A member commented on your content.',`#/content/${item.id}`);
    return { ok:true };
  },'member');
  route('POST','/api/content/(\\d+)/progress',c => {
    const item = contentFor(c,c.params[0]); demand(item.kind === 'course',400,'This is not a course.');
    const index = integer(c.body.lesson_index,'lesson',0,item.metadata.lessons.length-1);
    if (c.body.completed === false) s.run('DELETE FROM course_progress WHERE content_id=? AND user_id=? AND lesson_index=?',item.id,c.user.id,index);
    else s.run('INSERT OR IGNORE INTO course_progress VALUES(?,?,?,?)',item.id,c.user.id,index,now());
    return { ok:true };
  },'member');
}
