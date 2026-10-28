<?php
declare(strict_types=1);
namespace Concourse;
use Concourse\Support\Input;

/** Portable schema, installed under a caller-selected prefix. No existing table is overwritten. */
final class Schema
{
    public const VERSION = 2;
    public static function tables(): array
    {
        $created = 'created_at VARCHAR(30) NOT NULL';
        $dates = "$created, updated_at VARCHAR(30) NOT NULL";
        return [
            'settings' => 'setting_key VARCHAR(100) PRIMARY KEY, value TEXT NOT NULL',
            'users' => "id @PK, username VARCHAR(100) NOT NULL UNIQUE, username_key VARCHAR(100) NOT NULL UNIQUE, email VARCHAR(254) NOT NULL UNIQUE, password_hash VARCHAR(255), role VARCHAR(20) NOT NULL DEFAULT 'member', is_owner INTEGER NOT NULL DEFAULT 0, admin_permissions TEXT NOT NULL DEFAULT ('[]'), auth_epoch INTEGER NOT NULL DEFAULT 1, verified INTEGER NOT NULL DEFAULT 0, banned INTEGER NOT NULL DEFAULT 0, suspended_until VARCHAR(30), posting_until VARCHAR(30), approval_required INTEGER NOT NULL DEFAULT 0, bio TEXT NOT NULL DEFAULT (''), location VARCHAR(100) NOT NULL DEFAULT '', signature TEXT NOT NULL DEFAULT (''), color VARCHAR(7) NOT NULL DEFAULT '#147f8c', avatar_id INTEGER, cover_id INTEGER, mfa_secret TEXT, mfa_pending TEXT, $created",
            'groups' => "id @PK, name VARCHAR(100) NOT NULL UNIQUE, color VARCHAR(7) NOT NULL DEFAULT '#147f8c', min_posts INTEGER NOT NULL DEFAULT 0, min_reputation INTEGER NOT NULL DEFAULT 0, min_days INTEGER NOT NULL DEFAULT 0",
            'user_groups' => 'user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, automatic INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(user_id,group_id)',
            'categories' => 'id @PK, title VARCHAR(180) NOT NULL, position INTEGER NOT NULL DEFAULT 0',
            'forums' => "id @PK, category_id INTEGER NOT NULL, parent_id INTEGER, title VARCHAR(180) NOT NULL, description TEXT NOT NULL DEFAULT (''), rules TEXT NOT NULL DEFAULT (''), redirect_url VARCHAR(2048) NOT NULL DEFAULT '', prefixes TEXT NOT NULL DEFAULT ('[]'), require_approval INTEGER NOT NULL DEFAULT 0, icon VARCHAR(30) NOT NULL DEFAULT 'chat', color VARCHAR(7) NOT NULL DEFAULT '#147f8c', is_qa INTEGER NOT NULL DEFAULT 0, position INTEGER NOT NULL DEFAULT 0",
            'forum_permissions' => 'forum_id INTEGER NOT NULL, group_id INTEGER NOT NULL, can_view INTEGER NOT NULL DEFAULT 0, can_create INTEGER NOT NULL DEFAULT 0, can_reply INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(forum_id,group_id)',
            'moderator_scopes' => "user_id INTEGER NOT NULL, forum_id INTEGER NOT NULL, capabilities TEXT NOT NULL DEFAULT ('[\"edit\",\"hide\",\"lock\",\"move\",\"approve\"]'), PRIMARY KEY(user_id,forum_id)",
            'topics' => "id @PK, forum_id INTEGER NOT NULL, author_id INTEGER NOT NULL, title VARCHAR(180) NOT NULL, prefix VARCHAR(40) NOT NULL DEFAULT '', tags TEXT NOT NULL DEFAULT ('[]'), pinned INTEGER NOT NULL DEFAULT 0, locked INTEGER NOT NULL DEFAULT 0, hidden INTEGER NOT NULL DEFAULT 0, approved INTEGER NOT NULL DEFAULT 1, featured INTEGER NOT NULL DEFAULT 0, deleted_at VARCHAR(30), publish_at VARCHAR(30), solution_post_id INTEGER, assigned_to INTEGER, views INTEGER NOT NULL DEFAULT 0, $dates",
            'topic_redirects' => 'old_id INTEGER PRIMARY KEY, target_id INTEGER NOT NULL',
            'posts' => "id @PK, topic_id INTEGER NOT NULL, author_id INTEGER NOT NULL, body TEXT NOT NULL, hidden INTEGER NOT NULL DEFAULT 0, auto_hidden INTEGER NOT NULL DEFAULT 0, approved INTEGER NOT NULL DEFAULT 1, deleted_at VARCHAR(30), edited_at VARCHAR(30), $created",
            'post_revisions' => "id @PK, post_id INTEGER NOT NULL, editor_id INTEGER NOT NULL, body TEXT NOT NULL, reason VARCHAR(300) NOT NULL DEFAULT '', $created",
            'reactions' => 'post_id INTEGER NOT NULL, user_id INTEGER NOT NULL, kind VARCHAR(30) NOT NULL, PRIMARY KEY(post_id,user_id)',
            'follows' => 'topic_id INTEGER NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY(topic_id,user_id)',
            'forum_follows' => 'forum_id INTEGER NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY(forum_id,user_id)',
            'user_follows' => 'target_id INTEGER NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY(target_id,user_id)',
            'bookmarks' => 'topic_id INTEGER NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY(topic_id,user_id)',
            'topic_reads' => 'topic_id INTEGER NOT NULL, user_id INTEGER NOT NULL, read_at VARCHAR(30) NOT NULL, PRIMARY KEY(topic_id,user_id)',
            'drafts' => "id @PK, user_id INTEGER NOT NULL, draft_key VARCHAR(120) NOT NULL, title VARCHAR(180) NOT NULL DEFAULT '', body TEXT NOT NULL, $dates, UNIQUE(user_id,draft_key)",
            'streams' => "id @PK, user_id INTEGER NOT NULL, name VARCHAR(100) NOT NULL, filters TEXT NOT NULL, $created",
            'polls' => "id @PK, topic_id INTEGER NOT NULL, question VARCHAR(200) NOT NULL, max_choices INTEGER NOT NULL DEFAULT 1, closes_at VARCHAR(30), anonymous INTEGER NOT NULL DEFAULT 1",
            'poll_options' => 'id @PK, poll_id INTEGER NOT NULL, label VARCHAR(150) NOT NULL',
            'poll_votes' => 'poll_id INTEGER NOT NULL, user_id INTEGER NOT NULL, option_id INTEGER NOT NULL, PRIMARY KEY(poll_id,user_id,option_id)',
            'notifications' => "id @PK, user_id INTEGER NOT NULL, kind VARCHAR(30) NOT NULL DEFAULT 'reply', text VARCHAR(500) NOT NULL, href VARCHAR(500) NOT NULL, read_at VARCHAR(30), $created",
            'notification_preferences' => "user_id INTEGER PRIMARY KEY, in_app INTEGER NOT NULL DEFAULT 1, email INTEGER NOT NULL DEFAULT 0, digest VARCHAR(20) NOT NULL DEFAULT 'off', browser INTEGER NOT NULL DEFAULT 0, last_digest_at VARCHAR(30)",
            'ignored_users' => 'user_id INTEGER NOT NULL, target_id INTEGER NOT NULL, PRIMARY KEY(user_id,target_id)',
            'threads' => "id @PK, title VARCHAR(180) NOT NULL, $dates",
            'thread_members' => 'thread_id INTEGER NOT NULL, user_id INTEGER NOT NULL, read_at VARCHAR(30), left_at VARCHAR(30), PRIMARY KEY(thread_id,user_id)',
            'messages' => "id @PK, thread_id INTEGER NOT NULL, author_id INTEGER NOT NULL, body TEXT NOT NULL, $created",
            'reports' => "id @PK, target_type VARCHAR(30) NOT NULL, target_id INTEGER NOT NULL, reporter_id INTEGER NOT NULL, reason TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'open', $created",
            'warnings' => "id @PK, user_id INTEGER NOT NULL, moderator_id INTEGER NOT NULL, reason TEXT NOT NULL, points INTEGER NOT NULL, expires_at VARCHAR(30), acknowledged_at VARCHAR(30), $created",
            'audit_log' => "id @PK, actor_id INTEGER, action VARCHAR(60) NOT NULL, entity VARCHAR(40) NOT NULL, entity_id INTEGER, detail TEXT NOT NULL DEFAULT (''), $created",
            'assets' => "id @PK, owner_id INTEGER NOT NULL, name VARCHAR(180) NOT NULL, mime VARCHAR(100) NOT NULL, storage_name VARCHAR(100) NOT NULL, sha256 VARCHAR(64) NOT NULL, size INTEGER NOT NULL, $created",
            'post_assets' => 'post_id INTEGER NOT NULL, asset_id INTEGER NOT NULL, PRIMARY KEY(post_id,asset_id)',
            'message_assets' => 'message_id INTEGER NOT NULL, asset_id INTEGER NOT NULL, PRIMARY KEY(message_id,asset_id)',
            'auth_tokens' => "id @PK, user_id INTEGER NOT NULL, token_hash VARCHAR(64) NOT NULL UNIQUE, purpose VARCHAR(30) NOT NULL, expires_at VARCHAR(30) NOT NULL, used_at VARCHAR(30), $created",
            'mfa_recovery' => 'user_id INTEGER NOT NULL, code_hash VARCHAR(64) NOT NULL, PRIMARY KEY(user_id,code_hash)',
            'mail_queue' => "id @PK, recipient VARCHAR(254) NOT NULL, subject VARCHAR(250) NOT NULL, body TEXT NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, sent_at VARCHAR(30), last_error VARCHAR(500), $created",
            'rate_limits' => 'bucket VARCHAR(100) PRIMARY KEY, hits INTEGER NOT NULL DEFAULT 0, expires_at BIGINT NOT NULL',
            'badges' => "id @PK, name VARCHAR(100) NOT NULL, description TEXT NOT NULL, threshold_posts INTEGER NOT NULL DEFAULT 0, threshold_reputation INTEGER NOT NULL DEFAULT 0",
            'user_badges' => "user_id INTEGER NOT NULL, badge_id INTEGER NOT NULL, $created, PRIMARY KEY(user_id,badge_id)",
            'ranks' => 'id @PK, name VARCHAR(100) NOT NULL, points INTEGER NOT NULL',
            'clubs' => "id @PK, owner_id INTEGER NOT NULL, name VARCHAR(120) NOT NULL, description TEXT NOT NULL, visibility VARCHAR(20) NOT NULL, color VARCHAR(7) NOT NULL DEFAULT '#147f8c', $created",
            'club_members' => "club_id INTEGER NOT NULL, user_id INTEGER NOT NULL, status VARCHAR(20) NOT NULL, PRIMARY KEY(club_id,user_id)",
            'club_posts' => "id @PK, club_id INTEGER NOT NULL, author_id INTEGER NOT NULL, body TEXT NOT NULL, hidden INTEGER NOT NULL DEFAULT 0, $created",
            'events' => "id @PK, author_id INTEGER NOT NULL, club_id INTEGER, title VARCHAR(180) NOT NULL, body TEXT NOT NULL, location VARCHAR(200) NOT NULL, starts_at VARCHAR(30) NOT NULL, ends_at VARCHAR(30) NOT NULL, recurrence VARCHAR(20) NOT NULL DEFAULT 'none', $created",
            'event_rsvps' => 'event_id INTEGER NOT NULL, user_id INTEGER NOT NULL, response VARCHAR(20) NOT NULL, PRIMARY KEY(event_id,user_id)',
            'albums' => "id @PK, owner_id INTEGER NOT NULL, club_id INTEGER, title VARCHAR(180) NOT NULL, description TEXT NOT NULL DEFAULT (''), $created",
            'content' => "id @PK, author_id INTEGER NOT NULL, club_id INTEGER, album_id INTEGER, kind VARCHAR(20) NOT NULL, title VARCHAR(180) NOT NULL, body TEXT NOT NULL, metadata TEXT NOT NULL DEFAULT ('{}'), asset_id INTEGER, published INTEGER NOT NULL DEFAULT 1, publish_at VARCHAR(30), views INTEGER NOT NULL DEFAULT 0, downloads INTEGER NOT NULL DEFAULT 0, $dates",
            'content_comments' => "id @PK, content_id INTEGER NOT NULL, author_id INTEGER NOT NULL, body TEXT NOT NULL, hidden INTEGER NOT NULL DEFAULT 0, edited_at VARCHAR(30), $created",
            'content_assets' => 'content_id INTEGER NOT NULL, asset_id INTEGER NOT NULL, PRIMARY KEY(content_id,asset_id)',
            'databases' => "id @PK, title VARCHAR(180) NOT NULL, fields TEXT NOT NULL, allowed_groups TEXT NOT NULL DEFAULT ('[1,2,3,4]'), member_submissions INTEGER NOT NULL DEFAULT 0, $created",
            'records' => "id @PK, database_id INTEGER NOT NULL, author_id INTEGER NOT NULL, title VARCHAR(180) NOT NULL, field_values TEXT NOT NULL, approved INTEGER NOT NULL DEFAULT 1, $dates",
            'content_revisions' => "id @PK, content_id INTEGER NOT NULL, editor_id INTEGER NOT NULL, title VARCHAR(180) NOT NULL, body TEXT NOT NULL, metadata TEXT NOT NULL, $created",
            'download_releases' => "id @PK, content_id INTEGER NOT NULL, asset_id INTEGER NOT NULL, version VARCHAR(40) NOT NULL, changelog TEXT NOT NULL, $created",
            'reviews' => "id @PK, content_id INTEGER NOT NULL, user_id INTEGER NOT NULL, rating INTEGER NOT NULL, body TEXT NOT NULL, $created, UNIQUE(content_id,user_id)",
            'course_progress' => 'content_id INTEGER NOT NULL, user_id INTEGER NOT NULL, lesson_id VARCHAR(40) NOT NULL, completed_at VARCHAR(30) NOT NULL, PRIMARY KEY(content_id,user_id,lesson_id)',
            'quiz_attempts' => "id @PK, content_id INTEGER NOT NULL, user_id INTEGER NOT NULL, score INTEGER NOT NULL, passed INTEGER NOT NULL, $created",
            'certificates' => "id @PK, code VARCHAR(64) NOT NULL UNIQUE, content_id INTEGER NOT NULL, user_id INTEGER NOT NULL, $created, UNIQUE(content_id,user_id)",
            'api_tokens' => "id @PK, user_id INTEGER NOT NULL, name VARCHAR(100) NOT NULL, token_hash VARCHAR(64) NOT NULL UNIQUE, scopes TEXT NOT NULL, last_used_at VARCHAR(30), $created",
            'products' => "id @PK, title VARCHAR(180) NOT NULL, description TEXT NOT NULL, amount INTEGER NOT NULL, currency VARCHAR(3) NOT NULL DEFAULT 'gbp', interval_unit VARCHAR(10) NOT NULL DEFAULT 'once', group_id INTEGER, active INTEGER NOT NULL DEFAULT 1, $created",
            'orders' => "id @PK, user_id INTEGER NOT NULL, product_id INTEGER NOT NULL, amount INTEGER NOT NULL, currency VARCHAR(3) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', provider_session VARCHAR(255), subscription_id VARCHAR(255), $created, updated_at VARCHAR(30) NOT NULL",
            'payment_events' => "event_id VARCHAR(255) PRIMARY KEY, event_type VARCHAR(100) NOT NULL, $created",
            'subscriptions' => "id @PK, user_id INTEGER NOT NULL, product_id INTEGER NOT NULL, provider_id VARCHAR(255) NOT NULL UNIQUE, status VARCHAR(30) NOT NULL, renews_at VARCHAR(30), $created",
            'schema_versions' => 'version INTEGER PRIMARY KEY, installed_at VARCHAR(30) NOT NULL',
        ];
    }
    public static function install(Database $db): void
    {
        $pk = $db->driver === 'mysql' ? 'INTEGER AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        foreach (self::tables() as $name => $definition) {
            $sql = "CREATE TABLE {{$name}} (" . str_replace('@PK', $pk, $definition) . ')';
            if ($db->driver === 'mysql') $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $db->run($sql);
        }
        foreach ([['topics', 'forum_id,updated_at'], ['posts', 'topic_id,id'], ['notifications', 'user_id,id'], ['content', 'kind,published'], ['messages', 'thread_id,id']] as $i => [$table, $columns]) {
            $db->run("CREATE INDEX `{$db->prefix}idx_$i` ON {{$table}} ($columns)");
        }
        $db->insert('schema_versions', ['version' => self::VERSION, 'installed_at' => Input::now()]);
    }
}
