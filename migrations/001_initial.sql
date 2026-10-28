CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE users (
 id INTEGER PRIMARY KEY, username TEXT NOT NULL COLLATE NOCASE UNIQUE,
 email TEXT NOT NULL COLLATE NOCASE UNIQUE, password_hash TEXT,
 role TEXT NOT NULL DEFAULT 'member' CHECK(role IN ('member','moderator','admin')),
 bio TEXT NOT NULL DEFAULT '', location TEXT NOT NULL DEFAULT '',
 color TEXT NOT NULL DEFAULT '#147d92', banned INTEGER NOT NULL DEFAULT 0,
 created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now'))
);
CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE);
INSERT INTO groups VALUES (1,'Guests'),(2,'Members'),(3,'Moderators'),(4,'Administrators');
CREATE TABLE user_groups (user_id INTEGER REFERENCES users ON DELETE CASCADE, group_id INTEGER REFERENCES groups ON DELETE CASCADE, PRIMARY KEY(user_id,group_id));
CREATE TABLE sessions (id TEXT PRIMARY KEY, user_id INTEGER REFERENCES users ON DELETE CASCADE, csrf TEXT NOT NULL, expires_at INTEGER NOT NULL);
CREATE INDEX sessions_expiry ON sessions(expires_at);
CREATE TABLE categories (id INTEGER PRIMARY KEY, title TEXT NOT NULL, position INTEGER NOT NULL DEFAULT 0);
CREATE TABLE forums (id INTEGER PRIMARY KEY, category_id INTEGER NOT NULL REFERENCES categories, title TEXT NOT NULL, description TEXT NOT NULL DEFAULT '', icon TEXT NOT NULL DEFAULT 'chat', color TEXT NOT NULL DEFAULT '#147d92', is_qa INTEGER NOT NULL DEFAULT 0, position INTEGER NOT NULL DEFAULT 0);
CREATE TABLE forum_permissions (forum_id INTEGER REFERENCES forums ON DELETE CASCADE, group_id INTEGER REFERENCES groups ON DELETE CASCADE, can_view INTEGER NOT NULL DEFAULT 0, can_create INTEGER NOT NULL DEFAULT 0, can_reply INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(forum_id,group_id));
CREATE TABLE topics (id INTEGER PRIMARY KEY, forum_id INTEGER NOT NULL REFERENCES forums, author_id INTEGER NOT NULL REFERENCES users, title TEXT NOT NULL, tags TEXT NOT NULL DEFAULT '[]', pinned INTEGER NOT NULL DEFAULT 0, locked INTEGER NOT NULL DEFAULT 0, hidden INTEGER NOT NULL DEFAULT 0, solution_post_id INTEGER, views INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE INDEX topics_forum_date ON topics(forum_id,pinned DESC,updated_at DESC);
CREATE TABLE posts (id INTEGER PRIMARY KEY, topic_id INTEGER NOT NULL REFERENCES topics ON DELETE CASCADE, author_id INTEGER NOT NULL REFERENCES users, body TEXT NOT NULL, hidden INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, edited_at TEXT);
CREATE INDEX posts_topic ON posts(topic_id,id);
CREATE TABLE reactions (post_id INTEGER REFERENCES posts ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, kind TEXT NOT NULL CHECK(kind IN ('like','thanks','insightful','celebrate')), PRIMARY KEY(post_id,user_id));
CREATE TABLE follows (topic_id INTEGER REFERENCES topics ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, PRIMARY KEY(topic_id,user_id));
CREATE TABLE bookmarks (topic_id INTEGER REFERENCES topics ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, PRIMARY KEY(topic_id,user_id));
CREATE TABLE topic_reads (topic_id INTEGER REFERENCES topics ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, read_at TEXT NOT NULL, PRIMARY KEY(topic_id,user_id));
CREATE TABLE polls (id INTEGER PRIMARY KEY, topic_id INTEGER NOT NULL UNIQUE REFERENCES topics ON DELETE CASCADE, question TEXT NOT NULL);
CREATE TABLE poll_options (id INTEGER PRIMARY KEY, poll_id INTEGER NOT NULL REFERENCES polls ON DELETE CASCADE, label TEXT NOT NULL);
CREATE TABLE poll_votes (poll_id INTEGER REFERENCES polls ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, option_id INTEGER NOT NULL REFERENCES poll_options ON DELETE CASCADE, PRIMARY KEY(poll_id,user_id));
CREATE TABLE notifications (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users ON DELETE CASCADE, text TEXT NOT NULL, href TEXT NOT NULL, read_at TEXT, created_at TEXT NOT NULL);
CREATE INDEX notification_recipient ON notifications(user_id,id DESC);
CREATE TABLE threads (id INTEGER PRIMARY KEY, title TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE TABLE thread_members (thread_id INTEGER REFERENCES threads ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, PRIMARY KEY(thread_id,user_id));
CREATE TABLE messages (id INTEGER PRIMARY KEY, thread_id INTEGER NOT NULL REFERENCES threads ON DELETE CASCADE, author_id INTEGER NOT NULL REFERENCES users, body TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE reports (id INTEGER PRIMARY KEY, post_id INTEGER NOT NULL REFERENCES posts, reporter_id INTEGER NOT NULL REFERENCES users, reason TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open', created_at TEXT NOT NULL, UNIQUE(post_id,reporter_id));
CREATE TABLE warnings (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users, moderator_id INTEGER NOT NULL REFERENCES users, reason TEXT NOT NULL, points INTEGER NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE audit_log (id INTEGER PRIMARY KEY, actor_id INTEGER REFERENCES users, action TEXT NOT NULL, entity TEXT NOT NULL, entity_id INTEGER, detail TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL);
CREATE TABLE clubs (id INTEGER PRIMARY KEY, owner_id INTEGER NOT NULL REFERENCES users, name TEXT NOT NULL, description TEXT NOT NULL, visibility TEXT NOT NULL CHECK(visibility IN ('open','closed','private')), color TEXT NOT NULL DEFAULT '#147d92', created_at TEXT NOT NULL);
CREATE TABLE club_members (club_id INTEGER REFERENCES clubs ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, status TEXT NOT NULL CHECK(status IN ('pending','member','leader')), PRIMARY KEY(club_id,user_id));
CREATE TABLE club_posts (id INTEGER PRIMARY KEY, club_id INTEGER NOT NULL REFERENCES clubs ON DELETE CASCADE, author_id INTEGER NOT NULL REFERENCES users, body TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE events (id INTEGER PRIMARY KEY, author_id INTEGER NOT NULL REFERENCES users, title TEXT NOT NULL, body TEXT NOT NULL, location TEXT NOT NULL, starts_at TEXT NOT NULL, ends_at TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE event_rsvps (event_id INTEGER REFERENCES events ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, response TEXT NOT NULL CHECK(response IN ('going','maybe')), PRIMARY KEY(event_id,user_id));
CREATE TABLE assets (id INTEGER PRIMARY KEY, owner_id INTEGER NOT NULL REFERENCES users, name TEXT NOT NULL, mime TEXT NOT NULL, bytes BLOB NOT NULL, size INTEGER NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE post_assets (post_id INTEGER REFERENCES posts ON DELETE CASCADE, asset_id INTEGER REFERENCES assets ON DELETE CASCADE, PRIMARY KEY(post_id,asset_id));
CREATE TABLE content (id INTEGER PRIMARY KEY, author_id INTEGER NOT NULL REFERENCES users, kind TEXT NOT NULL CHECK(kind IN ('article','blog','gallery','download','page','course')), title TEXT NOT NULL, body TEXT NOT NULL, metadata TEXT NOT NULL DEFAULT '{}', asset_id INTEGER REFERENCES assets, published INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE INDEX content_kind ON content(kind,published,created_at DESC);
CREATE TABLE content_comments (id INTEGER PRIMARY KEY, content_id INTEGER NOT NULL REFERENCES content ON DELETE CASCADE, author_id INTEGER NOT NULL REFERENCES users, body TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE course_progress (content_id INTEGER REFERENCES content ON DELETE CASCADE, user_id INTEGER REFERENCES users ON DELETE CASCADE, lesson_index INTEGER NOT NULL, completed_at TEXT NOT NULL, PRIMARY KEY(content_id,user_id,lesson_index));
PRAGMA user_version=1;
