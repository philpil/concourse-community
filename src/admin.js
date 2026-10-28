import { demand, integer, text, publicUser } from './security.js';
import { insertId, now } from './database.js';
import { pagination } from './forums.js';

/** Administrative mutations are allow-listed, audited, and protected against losing the last admin. */
export function registerAdminRoutes(route,{ store:s, setting, audit, closeStreams, notify }) {
  route('GET','/api/admin/overview',() => ({
    totals:Object.fromEntries(['users','topics','posts','clubs','events','content','assets'].map(table => [table,s.one(`SELECT COUNT(*) count FROM ${table}`).count])),
    reports:s.one("SELECT COUNT(*) count FROM reports WHERE status='open'").count,
    daily:s.all("SELECT substr(created_at,1,10) day,COUNT(*) count FROM posts WHERE created_at>=strftime('%Y-%m-%dT00:00:00.000Z','now','-13 days') GROUP BY day ORDER BY day"),
    recent:s.all('SELECT a.*,u.username FROM audit_log a LEFT JOIN users u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 30'),
    settings:Object.fromEntries(s.all('SELECT * FROM settings').map(s => [s.key,s.value])),
    modules:[{ name:'Forums',status:'Working core' },{ name:'Messenger',status:'Working core' },{ name:'Clubs',status:'Working core' },{ name:'Events',status:'Working core' },{ name:'Publishing',status:'Working core' },{ name:'Gallery & downloads',status:'Working core' },{ name:'Courses',status:'Lessons & progress' },{ name:'Commerce',status:'Not implemented' },{ name:'SSO / email',status:'Not implemented' }],
  }),'admin');
  route('PATCH','/api/admin/settings',c => {
    const allowed = ['name','tagline','accent','announcement','registration'];
    s.transaction(() => {
      for (const key of allowed) if (Object.hasOwn(c.body,key)) {
        let value = String(c.body[key]);
        if (key === 'accent') demand(/^#[0-9a-f]{6}$/i.test(value),400,'Use a six-digit hex colour.');
        if (key === 'registration') demand(['true','false'].includes(value),400,'Invalid registration setting.');
        value = text(value,key,key === 'announcement' ? 3000 : key === 'tagline' ? 200 : 80,key === 'announcement' ? 0 : 1);
        s.run('INSERT INTO settings VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value',key,value);
      }
      audit(c.user,'settings','community',null);
    });
    return { ok:true };
  },'admin');
  route('GET','/api/admin/forums',() => ({ categories:s.all('SELECT * FROM categories ORDER BY position,id'),forums:s.all('SELECT * FROM forums ORDER BY position,id').map(f => ({ ...f,permissions:s.all('SELECT * FROM forum_permissions WHERE forum_id=?',f.id) })),groups:s.all('SELECT * FROM groups ORDER BY id') }),'admin');
  const forumData = body => {
    const category = integer(body.category_id);
    demand(s.one('SELECT id FROM categories WHERE id=?',category),400,'Category not found.');
    const color = body.color || '#147d92'; demand(/^#[0-9a-f]{6}$/i.test(color),400,'Invalid colour.');
    return [category,text(body.title,'Forum title',100,2),text(body.description || '','Description',1000,0),color,Number(body.is_qa === true),integer(body.position ?? 0,'position',0,10000)];
  };
  function permissions(id,items) {
    demand(Array.isArray(items) && items.length <= 100,400,'Provide a permissions list.');
    s.run('DELETE FROM forum_permissions WHERE forum_id=?',id);
    for (const p of items) {
      const group = integer(p.group_id); demand(s.one('SELECT id FROM groups WHERE id=?',group),400,'Group not found.');
      s.run('INSERT INTO forum_permissions VALUES(?,?,?,?,?)',id,group,Number(p.can_view === true),Number(p.can_create === true),Number(p.can_reply === true));
    }
  }
  route('POST','/api/admin/categories',c => ({ id:insertId(s.run('INSERT INTO categories(title,position) VALUES(?,?)',text(c.body.title,'Category',100,2),integer(c.body.position ?? 0,'position',0,10000))) }),'admin');
  route('POST','/api/admin/forums',c => ({ id:s.transaction(() => {
    const id = insertId(s.run('INSERT INTO forums(category_id,title,description,color,is_qa,position) VALUES(?,?,?,?,?,?)',...forumData(c.body)));
    permissions(id,c.body.permissions); audit(c.user,'create','forum',id); return id;
  }) }),'admin');
  route('PATCH','/api/admin/forums/(\\d+)',c => {
    const id = integer(c.params[0]); demand(s.one('SELECT id FROM forums WHERE id=?',id),404,'Forum not found.');
    s.transaction(() => { s.run('UPDATE forums SET category_id=?,title=?,description=?,color=?,is_qa=?,position=? WHERE id=?',...forumData(c.body),id); permissions(id,c.body.permissions); audit(c.user,'edit','forum',id); });
    return { ok:true };
  },'admin');
  route('POST','/api/admin/groups',c => ({ id:insertId(s.run('INSERT INTO groups(name) VALUES(?)',text(c.body.name,'Group name',80,2))) }),'admin');
  route('GET','/api/admin/users',c => {
    const p = pagination(c.url,30);
    return { items:s.all('SELECT * FROM users ORDER BY id DESC LIMIT ? OFFSET ?',p.size,p.offset).map(u => ({ ...publicUser(u),email:u.email,banned:Boolean(u.banned),groups:s.all('SELECT group_id FROM user_groups WHERE user_id=?',u.id).map(g => g.group_id) })),groups:s.all('SELECT * FROM groups WHERE id>4 ORDER BY id'),total:s.one('SELECT COUNT(*) count FROM users').count,...p };
  },'admin');
  route('PATCH','/api/admin/users/(\\d+)',c => {
    const id = integer(c.params[0]), target = s.one('SELECT * FROM users WHERE id=?',id); demand(target,404,'Member not found.');
    const role = c.body.role ?? target.role; demand(['admin','moderator','member'].includes(role),400,'Invalid role.');
    const banned = c.body.banned === undefined ? target.banned : Number(c.body.banned === true);
    demand(!(id === c.user.id && banned),400,'You cannot suspend your own account.');
    demand(!(target.role === 'admin' && (role !== 'admin' || banned) && s.one("SELECT COUNT(*) count FROM users WHERE role='admin' AND banned=0").count <= 1),400,'Keep at least one active administrator.');
    s.transaction(() => {
      s.run('UPDATE users SET role=?,banned=? WHERE id=?',role,banned,id);
      if (c.body.groups) {
        demand(Array.isArray(c.body.groups) && c.body.groups.length <= 30,400,'Invalid group list.');
        s.run('DELETE FROM user_groups WHERE user_id=?',id);
        for (const group of new Set(c.body.groups.map(g => integer(g)))) {
          demand(group > 4 && s.one('SELECT id FROM groups WHERE id=?',group),400,'Choose a custom group. Base groups follow account roles.');
          s.run('INSERT INTO user_groups VALUES(?,?)',id,group);
        }
      }
      if (banned || role !== target.role) s.run('DELETE FROM sessions WHERE user_id=?',id);
      audit(c.user,'update-member','user',id,`Role ${role}; suspended ${Boolean(banned)}`);
    });
    if (banned || role !== target.role) closeStreams(id);
    return { ok:true };
  },'admin');
  route('GET','/api/moderation',c => ({
    reports:s.all('SELECT r.*,p.body,p.topic_id,u.username AS reporter,t.title FROM reports r JOIN posts p ON p.id=r.post_id JOIN topics t ON t.id=p.topic_id JOIN users u ON u.id=r.reporter_id ORDER BY r.id DESC LIMIT 100').filter(r => { try { c.access.post(r.post_id); return true; } catch { return false; } }),
    warnings:s.all('SELECT w.*,u.username FROM warnings w JOIN users u ON u.id=w.user_id ORDER BY w.id DESC LIMIT 100'),
    log:s.all('SELECT a.*,u.username FROM audit_log a LEFT JOIN users u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 100'),
  }),'staff');
  route('POST','/api/moderation/reports/(\\d+)',c => {
    const report = s.one('SELECT * FROM reports WHERE id=?',integer(c.params[0])); demand(report,404,'Report not found.'); c.access.post(report.post_id);
    demand(['open','resolved','dismissed'].includes(c.body.status),400,'Invalid report status.');
    s.transaction(() => { s.run('UPDATE reports SET status=? WHERE id=?',c.body.status,report.id); audit(c.user,c.body.status,'report',report.id); });
    return { ok:true };
  },'staff');
  route('POST','/api/moderation/topics/(\\d+)',c => {
    const topic = c.access.topic(c.params[0]);
    demand(['lock','pin','hide','move'].includes(c.body.action),400,'Invalid moderation action.');
    s.transaction(() => {
      if (c.body.action === 'move') {
        const target = integer(c.body.forum_id); demand(s.one('SELECT id FROM forums WHERE id=?',target) && c.access.can(target),403,'Destination forum is not available.');
        s.run('UPDATE topics SET forum_id=?,solution_post_id=NULL WHERE id=?',target,topic.id);
      } else {
        const column = { lock:'locked',pin:'pinned',hide:'hidden' }[c.body.action];
        s.run(`UPDATE topics SET ${column}=? WHERE id=?`,Number(!topic[column]),topic.id);
      }
      audit(c.user,c.body.action,'topic',topic.id);
    });
    return { ok:true };
  },'staff');
  route('POST','/api/moderation/posts/(\\d+)',c => {
    const post = c.access.post(c.params[0]);
    s.transaction(() => {
      s.run('UPDATE posts SET hidden=? WHERE id=?',Number(!post.hidden),post.id);
      if (!post.hidden) s.run('UPDATE topics SET solution_post_id=NULL WHERE solution_post_id=?',post.id);
      audit(c.user,post.hidden ? 'restore' : 'hide','post',post.id);
    });
    return { ok:true };
  },'staff');
  route('POST','/api/moderation/warnings',c => {
    const userId = integer(c.body.user_id), target = s.one('SELECT * FROM users WHERE id=?',userId); demand(target,404,'Member not found.');
    demand(target.role === 'member' || c.user.role === 'admin',403,'Only administrators may warn staff.');
    const reason = text(c.body.reason,'Warning reason',2000,5), points = integer(c.body.points ?? 1,'points',0,100);
    s.transaction(() => { s.run('INSERT INTO warnings(user_id,moderator_id,reason,points,created_at) VALUES(?,?,?,?,?)',userId,c.user.id,reason,points,now()); audit(c.user,'warn','user',userId,reason); });
    notify(userId,'A moderator has issued an account warning. Please contact the community team.','#/settings');
    return { ok:true };
  },'staff');
  route('POST','/api/moderation/content/(\\d+)',c => {
    const item = s.one('SELECT * FROM content WHERE id=?',integer(c.params[0])); demand(item,404,'Content not found.');
    s.transaction(() => { s.run('UPDATE content SET published=? WHERE id=?',Number(!item.published),item.id); audit(c.user,item.published ? 'unpublish' : 'publish','content',item.id); });
    return { ok:true };
  },'staff');
}
