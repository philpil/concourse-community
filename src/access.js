import { demand, integer } from './security.js';

/** Permissions are enforced here for every API surface, including feeds and downloads. */
export function createAccess(store, user) {
  const staff = Boolean(user && ['moderator', 'admin'].includes(user.role));
  const groups = user ? [2, ...(staff ? [3] : []), ...(user.role === 'admin' ? [4] : []), ...store.all('SELECT group_id FROM user_groups WHERE user_id=?', user.id).map(g => g.group_id)] : [1];
  const permissions = store.all(`SELECT forum_id, MAX(can_view) AS view, MAX(can_create) AS create_topic, MAX(can_reply) AS reply FROM forum_permissions WHERE group_id IN (${groups.map(() => '?').join(',')}) GROUP BY forum_id`, ...groups);
  const can = (forumId, action = 'view') => user?.role === 'admin' || Boolean(permissions.find(p => p.forum_id === Number(forumId))?.[action]);
  const ids = () => store.all('SELECT id FROM forums').map(f => f.id).filter(id => can(id));
  const topic = (id) => {
    const result = store.one('SELECT t.*, f.title AS forum_title, f.is_qa FROM topics t JOIN forums f ON f.id=t.forum_id WHERE t.id=?', integer(id));
    demand(result && can(result.forum_id) && (!result.hidden || staff), 404, 'Discussion not found.');
    return result;
  };
  const post = (id) => {
    const result = store.one('SELECT * FROM posts WHERE id=?', integer(id));
    demand(result && (!result.hidden || staff), 404, 'Post not found.');
    topic(result.topic_id);
    return result;
  };
  const club = (id) => {
    const result = store.one('SELECT * FROM clubs WHERE id=?', integer(id));
    const membership = user && store.one('SELECT status FROM club_members WHERE club_id=? AND user_id=?', Number(id), user.id);
    const joined = membership && ['member','leader'].includes(membership.status);
    demand(result && (result.visibility !== 'private' || joined || staff), 404, 'Club not found.');
    return { ...result, membership: membership?.status || null, can_read: result.visibility === 'open' || Boolean(joined) || staff, can_manage: result.owner_id === user?.id || membership?.status === 'leader' || staff };
  };
  return { can, ids, topic, post, club, staff };
}
