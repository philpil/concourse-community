import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { resolve, extname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { openDatabase, now, insertId } from './database.js';
import { createAccess } from './access.js';
import { HttpError, demand, text, integer, publicUser, randomToken, digest, hashPassword, verifyPassword, createLimiter } from './security.js';
import { registerForumRoutes } from './forums.js';
import { registerCommunityRoutes } from './community.js';
import { registerAdminRoutes } from './admin.js';
import { seedCommunity } from './seed.js';

const publicDir = fileURLToPath(new URL('../public/', import.meta.url));
const MIME = { '.html':'text/html; charset=utf-8', '.js':'text/javascript; charset=utf-8', '.css':'text/css; charset=utf-8', '.svg':'image/svg+xml' };
export const SESSION_AGE = 7 * 86400_000;

/** Creates an isolated server/store pair. Tests use the same HTTP entry point as production. */
export function createApp(options = {}) {
  const production = options.production ?? process.env.NODE_ENV === 'production';
  const publicUrl = options.publicUrl ?? process.env.PUBLIC_URL;
  const setupToken = options.setupToken ?? process.env.SETUP_TOKEN;
  if (production && (!publicUrl?.startsWith('https://') || !setupToken || setupToken.length < 24)) throw new Error('Production requires an HTTPS PUBLIC_URL and a SETUP_TOKEN of at least 24 characters.');
  const store = openDatabase(options.databasePath || resolve(process.env.DATA_DIR || 'data', 'community.db'));
  const limit = createLimiter();
  const streams = new Map();
  const routes = [];
  const route = (method, path, handler, permission = 'public') => routes.push({ method, pattern: new RegExp(`^${path}$`), handler, permission });
  const setting = (key, fallback = '') => store.one('SELECT value FROM settings WHERE key=?', key)?.value ?? fallback;
  const audit = (user, action, entity, id, detail = '') => store.run('INSERT INTO audit_log(actor_id,action,entity,entity_id,detail,created_at) VALUES(?,?,?,?,?,?)', user.id, action, entity, id, detail, now());
  const notify = (userId, message, href) => {
    store.run('INSERT INTO notifications(user_id,text,href,created_at) VALUES(?,?,?,?)', userId, message, href, now());
    for (const stream of streams.get(userId) || []) stream.res.write('event: notification\ndata: {}\n\n');
  };
  const closeStreams = (userId) => { for (const stream of streams.get(userId) || []) stream.res.end(); };
  const services = { store, setting, audit, notify, closeStreams };

  function issueSession(res, userId = null, previous = null) {
    if (previous) store.run('DELETE FROM sessions WHERE id=?', previous.id);
    const raw = randomToken(), csrf = randomToken(), id = digest(raw);
    store.run('INSERT INTO sessions(id,user_id,csrf,expires_at) VALUES(?,?,?,?)', id, userId, csrf, Date.now() + SESSION_AGE);
    res.setHeader('Set-Cookie', `concourse_sid=${raw}; HttpOnly; SameSite=Lax; Path=/; Max-Age=${SESSION_AGE / 1000}${production || publicUrl?.startsWith('https:') ? '; Secure' : ''}`);
    return { id, user_id: userId, csrf };
  }

  route('GET', '/api/session', c => {
    if (!c.session) c.session = issueSession(c.res);
    return { user: publicUser(c.user), csrf: c.session.csrf, installed: Boolean(store.one('SELECT id FROM users WHERE role=\'admin\' LIMIT 1')), setup_token_required: Boolean(setupToken), settings: { name: setting('name','Concourse'), tagline: setting('tagline','A place for good conversations.'), accent: setting('accent','#137f8d'), registration: setting('registration','true') === 'true', announcement: setting('announcement','') } };
  });
  route('POST', '/api/setup', async c => {
    demand(!store.one('SELECT id FROM users WHERE role=\'admin\''), 409, 'Already installed.');
    limit(`setup:${c.ip}`, 6, 3600_000);
    demand(!setupToken || c.body.setup_token === setupToken, 403, 'Invalid installation token.');
    const username = validateUsername(c.body.username), email = validateEmail(c.body.email);
    const hash = await hashPassword(c.body.password);
    const name = text(c.body.name, 'Community name', 80);
    const id = store.transaction(() => {
      demand(!store.one('SELECT id FROM users WHERE role=\'admin\''), 409, 'Already installed.');
      const id = insertId(store.run('INSERT INTO users(username,email,password_hash,role) VALUES(?,?,?,\'admin\')',username,email,hash));
      store.run('INSERT INTO settings VALUES(?,?)','name',name);
      seedCommunity(store, id, c.body.samples === true);
      return id;
    });
    const session = issueSession(c.res, id, c.session);
    return { user: publicUser(store.one('SELECT * FROM users WHERE id=?', id)), csrf: session.csrf };
  });
  route('POST', '/api/auth/register', async c => {
    demand(store.one('SELECT id FROM users WHERE role=\'admin\''), 409, 'Install the community first.');
    demand(setting('registration','true') === 'true', 403, 'Registration is currently closed.');
    limit(`register:${c.ip}`, 5, 3600_000);
    const username = validateUsername(c.body.username), email = validateEmail(c.body.email), hash = await hashPassword(c.body.password);
    const id = insertId(store.run('INSERT INTO users(username,email,password_hash) VALUES(?,?,?)',username,email,hash));
    const session = issueSession(c.res, id, c.session);
    return { user: publicUser(store.one('SELECT * FROM users WHERE id=?',id)), csrf: session.csrf };
  });
  route('POST', '/api/auth/login', async c => {
    const identity = text(c.body.identity, 'Username or email', 254);
    limit(`login-ip:${c.ip}`, 20, 900_000);
    limit(`login-account:${digest(identity.toLowerCase())}`, 12, 900_000);
    const user = store.one('SELECT * FROM users WHERE username=? OR email=?',identity,identity);
    const valid = await verifyPassword(c.body.password, user?.password_hash);
    demand(valid && !user.banned, 401, 'The login details could not be verified.');
    const session = issueSession(c.res,user.id,c.session);
    return { user: publicUser(user), csrf: session.csrf };
  });
  route('POST', '/api/auth/logout', c => { closeStreams(c.user.id); return { csrf: issueSession(c.res, null, c.session).csrf }; }, 'member');
  route('GET', '/api/me', c => ({ ...publicUser(c.user), email:c.user.email }), 'member');
  route('PATCH', '/api/me', c => {
    const bio = text(c.body.bio ?? '', 'Bio', 2000, 0), location = text(c.body.location ?? '', 'Location', 100, 0);
    store.run('UPDATE users SET bio=?,location=? WHERE id=?',bio,location,c.user.id);
    return publicUser(store.one('SELECT * FROM users WHERE id=?',c.user.id));
  },'member');
  route('POST', '/api/me/password', async c => {
    demand(await verifyPassword(c.body.current_password,c.user.password_hash),403,'Current password is incorrect.');
    const hash = await hashPassword(c.body.password);
    store.transaction(() => { store.run('UPDATE users SET password_hash=? WHERE id=?',hash,c.user.id); store.run('DELETE FROM sessions WHERE user_id=?',c.user.id); });
    closeStreams(c.user.id);
    return { csrf: issueSession(c.res,c.user.id).csrf };
  },'member');
  route('GET', '/api/notifications', c => ({ items:store.all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50',c.user.id), unread:store.one('SELECT COUNT(*) count FROM notifications WHERE user_id=? AND read_at IS NULL',c.user.id).count }), 'member');
  route('POST', '/api/notifications/read', c => { store.run('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL',now(),c.user.id); return { ok:true }; },'member');
  route('GET', '/api/events/stream', c => {
    const own = streams.get(c.user.id) || new Set();
    demand(own.size < 5,429,'Too many live connections.');
    c.res.writeHead(200,{ 'Content-Type':'text/event-stream', 'Cache-Control':'no-store', 'X-Accel-Buffering':'no', Connection:'keep-alive' });
    c.res.write('retry: 5000\nevent: ready\ndata: {}\n\n');
    const stream = { res:c.res, sessionId:c.session.id };
    own.add(stream); streams.set(c.user.id,own);
    const timer = setInterval(() => {
      const active = store.one('SELECT s.id FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.expires_at>? AND u.banned=0',stream.sessionId,Date.now());
      if (!active) c.res.end(); else c.res.write(': heartbeat\n\n');
    },25000);
    timer.unref();
    c.req.on('close',() => { clearInterval(timer); own.delete(stream); if (!own.size) streams.delete(c.user.id); });
    return { streamed:true };
  },'member');

  registerForumRoutes(route,services);
  registerCommunityRoutes(route,services);
  registerAdminRoutes(route,services);

  const server = createServer(async (req,res) => {
    res.setHeader('X-Content-Type-Options','nosniff');
    res.setHeader('Referrer-Policy','same-origin');
    res.setHeader('X-Frame-Options','DENY');
    res.setHeader('Permissions-Policy','camera=(), microphone=(), geolocation=()');
    res.setHeader('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    if (production) res.setHeader('Strict-Transport-Security','max-age=31536000');
    try {
      const url = new URL(req.url,'http://localhost');
      if (url.pathname.startsWith('/api/')) {
        res.setHeader('Cache-Control','no-store');
        const cookie = req.headers.cookie?.match(/(?:^|;\s*)concourse_sid=([\w-]{43})(?:;|$)/)?.[1];
        const session = cookie && store.one('SELECT * FROM sessions WHERE id=? AND expires_at>?',digest(cookie),Date.now());
        const candidate = session?.user_id && store.one('SELECT * FROM users WHERE id=?',session.user_id);
        const user = candidate && !candidate.banned ? candidate : null;
        const ip = req.socket.remoteAddress || 'unknown';
        const found = routes.find(r => r.method === req.method && r.pattern.test(url.pathname));
        demand(found,404,'Endpoint not found.');
        if (found.permission !== 'public') demand(user,401,'Please sign in to continue.');
        if (found.permission === 'staff') demand(['admin','moderator'].includes(user.role),403,'Staff access required.');
        if (found.permission === 'admin') demand(user.role === 'admin',403,'Administrator access required.');
        let body = {};
        if (!['GET','HEAD'].includes(req.method)) {
          demand(session && req.headers['x-csrf-token'] === session.csrf,403,'Your session expired. Reload and try again.');
          const origin = req.headers.origin;
          if (origin) demand(origin === (publicUrl || `http://${req.headers.host}`),403,'Request origin is not allowed.');
          limit(`write:${session.id}`,120);
          body = await readJson(req,url.pathname === '/api/assets' ? 12 * 1024 * 1024 : 256 * 1024);
        } else if (url.pathname !== '/api/events/stream') limit(`read:${ip}`,1000);
        const params = url.pathname.match(found.pattern).slice(1);
        const context = { req,res,url,body,params,session,user,ip,access:createAccess(store,user) };
        const result = await found.handler(context);
        if (!res.writableEnded && !res.headersSent) sendJson(res,200,result ?? { ok:true });
      } else {
        demand(req.method === 'GET' || req.method === 'HEAD',405,'Method not allowed.');
        const name = url.pathname === '/' || !extname(url.pathname) ? 'index.html' : url.pathname.slice(1);
        const file = resolve(publicDir,name);
        demand(file.startsWith(publicDir) && MIME[extname(file)],404,'File not found.');
        const bytes = await readFile(file);
        res.writeHead(200,{ 'Content-Type':MIME[extname(file)], 'Cache-Control':name === 'index.html' ? 'no-cache' : 'public, max-age=300' });
        res.end(req.method === 'HEAD' ? undefined : bytes);
      }
    } catch (error) {
      if (res.headersSent) { res.end(); return; }
      const constraint = error.code?.startsWith('ERR_SQLITE') && /UNIQUE constraint failed/.test(error.message);
      const status = constraint ? 409 : error.status || (error.code === 'ENOENT' ? 404 : 500);
      if (status === 500) console.error('Request failed:',error);
      sendJson(res,status,{ error:constraint ? 'That name, email or action already exists.' : status === 500 ? 'An unexpected error occurred.' : error.message });
    }
  });
  server.requestTimeout = 30_000;
  server.headersTimeout = 15_000;
  const cleaner = setInterval(() => store.run('DELETE FROM sessions WHERE expires_at<?',Date.now()),3600_000);
  cleaner.unref();
  return { server,store, close:async () => { clearInterval(cleaner); for (const own of streams.values()) for (const stream of own) stream.res.end(); await new Promise(resolve => server.close(resolve)); store.close(); } };
}
function sendJson(res,status,value) { res.writeHead(status,{ 'Content-Type':'application/json; charset=utf-8' }); res.end(JSON.stringify(value)); }
async function readJson(req,max) {
  demand(req.headers['content-type']?.split(';')[0] === 'application/json',415,'Send application/json.');
  let size = 0; const chunks = [];
  for await (const chunk of req) { size += chunk.length; demand(size <= max,413,'Request too large.'); chunks.push(chunk); }
  try { const body = JSON.parse(Buffer.concat(chunks).toString('utf8')); demand(body && typeof body === 'object' && !Array.isArray(body),400,'Invalid request body.'); return body; }
  catch { throw new HttpError(400,'Invalid JSON request.'); }
}
function validateUsername(input) { const value = text(input,'Username',30,3); demand(/^[\p{L}\p{N}_ -]+$/u.test(value),400,'Username can contain letters, numbers, spaces, underscores and hyphens.'); return value; }
function validateEmail(input) { const value = text(input,'Email',254); demand(/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value),400,'Enter a valid email address.'); return value.toLowerCase(); }
