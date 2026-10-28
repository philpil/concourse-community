import { demand, integer, text, publicUser, validateUpload } from './security.js';
import { now, insertId } from './database.js';

const tagsOf = value => {
  demand(value === undefined || Array.isArray(value),400,'Tags must be a list.');
  return [...new Set((value || []).slice(0,8).map(t => text(t,'Tag',25).toLowerCase()))];
};
export function pagination(url, size = 25) {
  const page = integer(url.searchParams.get('page') || 1,'page',1,100000);
  return { page, size, offset:(page-1)*size };
}

/** Forum domain: a single access policy guards lists, individual posts, search and assets. */
export function registerForumRoutes(route,{ store:s, notify, audit }) {
  const listTopics = (c,extra = '',extraParams = []) => {
    const ids = c.access.ids(), p = pagination(c.url);
    if (!ids.length) return { items:[],total:0,...p };
    const conditions = `t.forum_id IN (${ids.map(() => '?')}) AND (t.hidden=0 OR ?=1) ${extra}`;
    const params = [...ids,Number(c.access.staff),...extraParams];
    const items = s.all(`SELECT t.*,u.username,u.color,f.title AS forum_title,f.is_qa,
      (SELECT COUNT(*) FROM posts WHERE topic_id=t.id AND (hidden=0 OR ?=1)) AS post_count,
      (SELECT username FROM posts JOIN users ON users.id=posts.author_id WHERE topic_id=t.id AND (posts.hidden=0 OR ?=1) ORDER BY posts.id DESC LIMIT 1) AS last_author,
      (SELECT COUNT(*) FROM bookmarks WHERE topic_id=t.id AND user_id=?) AS bookmarked,
      (SELECT read_at FROM topic_reads WHERE topic_id=t.id AND user_id=?) AS read_at
      FROM topics t JOIN users u ON u.id=t.author_id JOIN forums f ON f.id=t.forum_id
      WHERE ${conditions} ORDER BY t.pinned DESC,t.updated_at DESC,t.id DESC LIMIT ? OFFSET ?`,Number(c.access.staff),Number(c.access.staff),c.user?.id || 0,c.user?.id || 0,...params,p.size,p.offset);
    return { items:items.map(t => ({ ...t,tags:JSON.parse(t.tags) })), total:s.one(`SELECT COUNT(*) count FROM topics t WHERE ${conditions}`,...params).count,...p };
  };
  const attach = (c,postId,ids) => {
    demand(!ids || Array.isArray(ids) && ids.length <= 5,400,'Attach up to five files.');
    for (const id of ids || []) {
      const asset = s.one('SELECT * FROM assets WHERE id=? AND owner_id=?',integer(id),c.user.id);
      demand(asset,400,'Attachment not found or not owned by you.');
      s.run('INSERT OR IGNORE INTO post_assets VALUES(?,?)',postId,asset.id);
    }
  };
  const announceReply = (c,topicId,body) => {
    const target = c.access.topic(topicId);
    const recipients = new Set(s.all('SELECT user_id FROM follows WHERE topic_id=?',topicId).map(f => f.user_id));
    recipients.add(target.author_id);
    for (const match of body.matchAll(/@([\p{L}\p{N}_-]{3,30})/gu)) {
      const user = s.one('SELECT id FROM users WHERE username=?',match[1]);
      if (user) recipients.add(user.id);
    }
    for (const id of recipients) if (id !== c.user.id) notify(id,'There is new activity in a discussion you follow or were mentioned in.',`#/topic/${topicId}`);
  };
  route('GET','/api/forums',c => {
    const forums = s.all('SELECT * FROM forums ORDER BY position,id').filter(f => c.access.can(f.id)).map(f => ({
      ...f, can_create:Boolean(c.user && c.access.can(f.id,'create_topic')),
      topic_count:s.one('SELECT COUNT(*) count FROM topics WHERE forum_id=? AND (hidden=0 OR ?=1)',f.id,Number(c.access.staff)).count,
      post_count:s.one('SELECT COUNT(*) count FROM posts p JOIN topics t ON t.id=p.topic_id WHERE t.forum_id=? AND ((t.hidden=0 AND p.hidden=0) OR ?=1)',f.id,Number(c.access.staff)).count,
      latest:s.one('SELECT t.id,t.title,t.updated_at,u.username FROM topics t JOIN users u ON u.id=t.author_id WHERE t.forum_id=? AND (t.hidden=0 OR ?=1) ORDER BY t.updated_at DESC,t.id DESC LIMIT 1',f.id,Number(c.access.staff)) || null,
    }));
    return { categories:s.all('SELECT * FROM categories ORDER BY position,id').map(cat => ({ ...cat,forums:forums.filter(f => f.category_id === cat.id) })).filter(cat => cat.forums.length), stats:{ topics:forums.reduce((n,f) => n+f.topic_count,0),posts:forums.reduce((n,f) => n+f.post_count,0),members:s.one('SELECT COUNT(*) count FROM users WHERE banned=0').count } };
  });
  route('GET','/api/topics',c => {
    const forum = c.url.searchParams.get('forum'), filter = c.url.searchParams.get('filter');
    let extra = '', params = [];
    if (forum) { demand(c.access.can(integer(forum)),404,'Forum not found.'); extra += ' AND t.forum_id=?'; params.push(Number(forum)); }
    if (filter === 'unread') { demand(c.user,401,'Sign in to view unread discussions.'); extra += ' AND NOT EXISTS (SELECT 1 FROM topic_reads r WHERE r.topic_id=t.id AND r.user_id=? AND r.read_at>=t.updated_at)'; params.push(c.user.id); }
    if (filter === 'following' || filter === 'bookmarks') { demand(c.user,401,'Please sign in.'); extra += ` AND EXISTS (SELECT 1 FROM ${filter === 'following' ? 'follows' : 'bookmarks'} b WHERE b.topic_id=t.id AND b.user_id=?)`; params.push(c.user.id); }
    if (c.url.searchParams.get('tag')) { extra += ' AND EXISTS (SELECT 1 FROM json_each(t.tags) WHERE value=?)'; params.push(text(c.url.searchParams.get('tag'),'Tag',25)); }
    return listTopics(c,extra,params);
  });
  route('GET','/api/search',c => {
    const q = text(c.url.searchParams.get('q'),'Search query',100,2);
    const query = `%${q.replace(/[\\%_]/g,'\\$&')}%`;
    return listTopics(c," AND (t.title LIKE ? ESCAPE '\\' OR EXISTS (SELECT 1 FROM posts p WHERE p.topic_id=t.id AND (p.hidden=0 OR ?=1) AND p.body LIKE ? ESCAPE '\\'))",[query,Number(c.access.staff),query]);
  });
  route('POST','/api/topics',c => {
    const forumId = integer(c.body.forum_id), title = text(c.body.title,'Title',180,3), body = text(c.body.body,'Post',40000,2), tags = tagsOf(c.body.tags);
    demand(s.one('SELECT id FROM forums WHERE id=?',forumId) && c.access.can(forumId) && c.access.can(forumId,'create_topic'),403,'You cannot create discussions here.');
    const poll = c.body.poll;
    if (poll) { text(poll.question,'Poll question',200); demand(Array.isArray(poll.options) && poll.options.length >= 2 && poll.options.length <= 10,400,'Polls need 2–10 options.'); poll.options.forEach(o => text(o,'Poll option',100)); }
    const id = s.transaction(() => {
      const timestamp = now();
      const id = insertId(s.run('INSERT INTO topics(forum_id,author_id,title,tags,created_at,updated_at) VALUES(?,?,?,?,?,?)',forumId,c.user.id,title,JSON.stringify(tags),timestamp,timestamp));
      const postId = insertId(s.run('INSERT INTO posts(topic_id,author_id,body,created_at) VALUES(?,?,?,?)',id,c.user.id,body,timestamp));
      attach(c,postId,c.body.attachments);
      s.run('INSERT INTO follows VALUES(?,?)',id,c.user.id);
      if (poll) { const pollId = insertId(s.run('INSERT INTO polls(topic_id,question) VALUES(?,?)',id,poll.question.trim())); for (const option of poll.options) s.run('INSERT INTO poll_options(poll_id,label) VALUES(?,?)',pollId,option.trim()); }
      return id;
    });
    return { id };
  },'member');
  route('GET','/api/topics/(\\d+)',c => {
    const topic = c.access.topic(c.params[0]), p = pagination(c.url,20);
    s.run('UPDATE topics SET views=views+1 WHERE id=?',topic.id);
    const posts = s.all(`SELECT p.*,u.username,u.role,u.color,u.bio,u.created_at AS joined_at,
      (SELECT COUNT(*) FROM posts WHERE author_id=u.id AND hidden=0 AND topic_id IN (SELECT id FROM topics WHERE forum_id IN (${c.access.ids().map(() => '?').join(',') || 'NULL'}) AND hidden=0)) AS author_posts
      FROM posts p JOIN users u ON u.id=p.author_id WHERE p.topic_id=? AND (p.hidden=0 OR ?=1) ORDER BY p.id LIMIT ? OFFSET ?`,...c.access.ids(),topic.id,Number(c.access.staff),p.size,p.offset).map(post => ({ ...post,
        attachments:s.all('SELECT a.id,a.name,a.mime,a.size FROM assets a JOIN post_assets p ON p.asset_id=a.id WHERE p.post_id=?',post.id),
        reactions:s.all('SELECT kind,COUNT(*) count FROM reactions WHERE post_id=? GROUP BY kind',post.id),
        my_reaction:c.user ? s.one('SELECT kind FROM reactions WHERE post_id=? AND user_id=?',post.id,c.user.id)?.kind : null,
        can_edit:Boolean(c.user && (post.author_id === c.user.id && !topic.locked && c.access.can(topic.forum_id,'reply') || c.access.staff)),
    }));
    const poll = s.one('SELECT * FROM polls WHERE topic_id=?',topic.id);
    if (poll) { poll.options = s.all('SELECT o.*, (SELECT COUNT(*) FROM poll_votes WHERE option_id=o.id) votes FROM poll_options o WHERE poll_id=?',poll.id); poll.my_vote = c.user ? s.one('SELECT option_id FROM poll_votes WHERE poll_id=? AND user_id=?',poll.id,c.user.id)?.option_id : null; }
    if (c.user) s.run('INSERT INTO topic_reads VALUES(?,?,?) ON CONFLICT(topic_id,user_id) DO UPDATE SET read_at=excluded.read_at',topic.id,c.user.id,now());
    return { ...topic,tags:JSON.parse(topic.tags),posts,poll:poll || null,...p,
      total:s.one('SELECT COUNT(*) count FROM posts WHERE topic_id=? AND (hidden=0 OR ?=1)',topic.id,Number(c.access.staff)).count,
      can_reply:Boolean(c.user && c.access.can(topic.forum_id,'reply') && (!topic.locked || c.access.staff)),
      following:Boolean(c.user && s.one('SELECT 1 FROM follows WHERE topic_id=? AND user_id=?',topic.id,c.user.id)),
      bookmarked:Boolean(c.user && s.one('SELECT 1 FROM bookmarks WHERE topic_id=? AND user_id=?',topic.id,c.user.id)),
    };
  });
  route('POST','/api/topics/(\\d+)/posts',c => {
    const topic = c.access.topic(c.params[0]);
    demand(c.access.can(topic.forum_id,'reply') && (!topic.locked || c.access.staff),403,'Replies are closed.');
    const body = text(c.body.body,'Reply',40000,2);
    const id = s.transaction(() => {
      const id = insertId(s.run('INSERT INTO posts(topic_id,author_id,body,created_at) VALUES(?,?,?,?)',topic.id,c.user.id,body,now()));
      attach(c,id,c.body.attachments);
      s.run('UPDATE topics SET updated_at=? WHERE id=?',now(),topic.id);
      return id;
    });
    announceReply(c,topic.id,body);
    return { id };
  },'member');
  route('PATCH','/api/posts/(\\d+)',c => {
    const post = c.access.post(c.params[0]), topic = c.access.topic(post.topic_id);
    demand(c.access.staff || post.author_id === c.user.id && c.access.can(topic.forum_id,'reply') && !topic.locked,403,'You cannot edit this post.');
    s.run('UPDATE posts SET body=?,edited_at=? WHERE id=?',text(c.body.body,'Post',40000,2),now(),post.id);
    audit(c.user,'edit','post',post.id);
    return { ok:true };
  },'member');
  route('POST','/api/posts/(\\d+)/react',c => {
    const post = c.access.post(c.params[0]);
    demand(post.author_id !== c.user.id,400,'You cannot react to your own post.');
    demand(['like','thanks','insightful','celebrate'].includes(c.body.kind),400,'Invalid reaction.');
    const existing = s.one('SELECT kind FROM reactions WHERE post_id=? AND user_id=?',post.id,c.user.id);
    if (existing?.kind === c.body.kind) s.run('DELETE FROM reactions WHERE post_id=? AND user_id=?',post.id,c.user.id);
    else s.run('INSERT INTO reactions VALUES(?,?,?) ON CONFLICT(post_id,user_id) DO UPDATE SET kind=excluded.kind',post.id,c.user.id,c.body.kind);
    if (!existing) notify(post.author_id,'A member reacted to your contribution.',`#/topic/${post.topic_id}`);
    return { ok:true };
  },'member');
  for (const [action,table] of [['follow','follows'],['bookmark','bookmarks']]) route('POST',`/api/topics/(\\d+)/${action}`,c => {
    const topic = c.access.topic(c.params[0]);
    const exists = s.one(`SELECT 1 FROM ${table} WHERE topic_id=? AND user_id=?`,topic.id,c.user.id);
    if (exists) s.run(`DELETE FROM ${table} WHERE topic_id=? AND user_id=?`,topic.id,c.user.id);
    else s.run(`INSERT INTO ${table} VALUES(?,?)`,topic.id,c.user.id);
    return { active:!exists };
  },'member');
  route('POST','/api/topics/(\\d+)/solution',c => {
    const topic = c.access.topic(c.params[0]);
    demand(topic.is_qa && (topic.author_id === c.user.id || c.access.staff),403,'Only the question author or staff may accept an answer.');
    const post = c.access.post(c.body.post_id);
    demand(post.topic_id === topic.id,400,'Answer must belong to this question.');
    s.run('UPDATE topics SET solution_post_id=? WHERE id=?',topic.solution_post_id === post.id ? null : post.id,topic.id);
    return { ok:true };
  },'member');
  route('POST','/api/polls/(\\d+)/vote',c => {
    const poll = s.one('SELECT * FROM polls WHERE id=?',integer(c.params[0]));
    demand(poll,404,'Poll not found.');
    const topic = c.access.topic(poll.topic_id);
    demand(!topic.locked && c.access.can(topic.forum_id,'reply'),403,'Voting is closed.');
    const optionId = integer(c.body.option_id);
    demand(s.one('SELECT id FROM poll_options WHERE poll_id=? AND id=?',poll.id,optionId),400,'Invalid option.');
    s.run('INSERT INTO poll_votes VALUES(?,?,?) ON CONFLICT(poll_id,user_id) DO UPDATE SET option_id=excluded.option_id',poll.id,c.user.id,optionId);
    return { ok:true };
  },'member');
  route('POST','/api/posts/(\\d+)/report',c => {
    const post = c.access.post(c.params[0]);
    s.run('INSERT INTO reports(post_id,reporter_id,reason,created_at) VALUES(?,?,?,?)',post.id,c.user.id,text(c.body.reason,'Reason',2000,5),now());
    for (const staff of s.all("SELECT id FROM users WHERE role IN ('admin','moderator') AND banned=0")) notify(staff.id,'A new content report needs review.','#/moderation');
    return { ok:true };
  },'member');
  route('POST','/api/assets',c => {
    demand(s.one('SELECT COALESCE(SUM(size),0) total FROM assets WHERE owner_id=?',c.user.id).total < 100 * 1024 * 1024,403,'Your 100 MB upload allowance is full.');
    const asset = validateUpload(c.body);
    const id = insertId(s.run('INSERT INTO assets(owner_id,name,mime,bytes,size,created_at) VALUES(?,?,?,?,?,?)',c.user.id,asset.name,asset.mime,asset.bytes,asset.size,now()));
    return { id,name:asset.name,mime:asset.mime,size:asset.size };
  },'member');
  route('GET','/api/assets/(\\d+)',c => {
    const asset = s.one('SELECT * FROM assets WHERE id=?',integer(c.params[0]));
    demand(asset,404,'File not found.');
    let allowed = asset.owner_id === c.user?.id || c.access.staff;
    if (!allowed) for (const post of s.all('SELECT p.* FROM posts p JOIN post_assets a ON a.post_id=p.id WHERE a.asset_id=?',asset.id)) {
      try { c.access.post(post.id); allowed = true; break; } catch { /* A private attachment must not become public via a direct URL. */ }
    }
    if (!allowed) allowed = Boolean(s.one('SELECT id FROM content WHERE asset_id=? AND published=1',asset.id));
    demand(allowed,404,'File not found.');
    const inline = asset.mime.startsWith('image/');
    c.res.writeHead(200,{ 'Content-Type':asset.mime, 'Content-Length':asset.size, 'Content-Disposition':`${inline ? 'inline' : 'attachment'}; filename="${asset.name.replace(/[^a-zA-Z0-9._ -]/g,'_')}"; filename*=UTF-8''${encodeURIComponent(asset.name)}`, 'Content-Security-Policy':"default-src 'none'; sandbox", 'Cache-Control':'private, no-store' });
    c.res.end(Buffer.from(asset.bytes));
  });
  route('GET','/api/members',c => {
    const q = String(c.url.searchParams.get('q') || '').slice(0,30), p = pagination(c.url,24);
    const members = s.all('SELECT * FROM users WHERE banned=0 AND username LIKE ? ORDER BY username LIMIT ? OFFSET ?',`%${q}%`,p.size,p.offset).map(publicUser);
    return { items:members,total:s.one('SELECT COUNT(*) count FROM users WHERE banned=0 AND username LIKE ?',`%${q}%`).count,...p };
  });
  route('GET','/api/members/(\\d+)',c => {
    const user = s.one('SELECT * FROM users WHERE id=?',integer(c.params[0]));
    demand(user && !user.banned,404,'Member not found.');
    const topics = listTopics(c,' AND t.author_id=?',[user.id]);
    return { ...publicUser(user),topics:topics.items,total_topics:topics.total };
  });
  route('GET','/api/leaderboard',c => {
    const ids = c.access.ids();
    if (!ids.length) return { items:[] };
    return { items:s.all(`SELECT u.id,u.username,u.color,u.role,COUNT(r.user_id) reputation FROM users u JOIN posts p ON p.author_id=u.id JOIN topics t ON t.id=p.topic_id LEFT JOIN reactions r ON r.post_id=p.id WHERE t.forum_id IN (${ids.map(() => '?')}) AND t.hidden=0 AND p.hidden=0 AND u.banned=0 GROUP BY u.id ORDER BY reputation DESC,u.username LIMIT 20`,...ids) };
  });
}
