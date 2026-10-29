<?php
declare(strict_types=1);
namespace Concourse;

use Concourse\Support\HttpError;
use Concourse\Support\Input;

final class Access
{
    private array $permissions;
    public function __construct(private readonly Database $db, public readonly ?array $user)
    {
        $groups = $user ? [2] : [1];
        if($this->admin('forums')||($user['role']??'')==='moderator'&&!$db->one('SELECT user_id FROM {moderator_scopes} WHERE user_id=?',[$user['id']]))$groups[]=3;
        if ($user) foreach ($db->all('SELECT group_id FROM {user_groups} WHERE user_id=?', [$user['id']]) as $row) $groups[] = (int)$row['group_id'];
        $this->permissions = $db->all('SELECT forum_id,MAX(can_view) AS can_view,MAX(can_create) AS can_create,MAX(can_reply) AS can_reply FROM {forum_permissions} WHERE group_id IN (' . $db->listMarks($groups) . ') GROUP BY forum_id', $groups);
    }
    public function forumStaff(): bool { return ($this->user['role']??'')==='moderator'||$this->admin('forums'); }
    public function globalModerator(): bool { return ($this->user['role']??'')==='moderator'&&!$this->db->one('SELECT user_id FROM {moderator_scopes} WHERE user_id=?',[$this->user['id']]); }
    public function staff(): bool { return $this->admin('content')||$this->globalModerator(); }
    public function memberStaff(): bool { return $this->admin('members')||$this->globalModerator(); }
    public function admin(string $section = ''): bool
    {
        if (($this->user['role'] ?? '') !== 'admin') return false;
        return (bool)$this->user['is_owner'] || $section !== '' && in_array($section, Input::json($this->user['admin_permissions']), true);
    }
    public function can(int $id, string $action = 'view', array $visited = []): bool
    {
        if (isset($visited[$id])) return false;
        $visited[$id] = true;
        $forum = $this->db->one('SELECT parent_id FROM {forums} WHERE id=?', [$id]);
        if (!$forum) return false;
        if ($this->admin('forums')) return true;
        if ($forum['parent_id'] && !$this->can((int)$forum['parent_id'], 'view', $visited)) return false;
        foreach ($this->permissions as $permission) if ((int)$permission['forum_id'] === $id) return (bool)$permission['can_view'] && (bool)$permission['can_' . ($action === 'create_topic' ? 'create' : $action)];
        return false;
    }
    public function ids(): array
    {
        return array_values(array_filter(array_map(static fn(array $f): int => (int)$f['id'], $this->db->all('SELECT id FROM {forums}')), fn(int $id): bool => $this->can($id)));
    }
    public function moderate(int $forum, string $capability = 'hide'): bool
    {
        if ($this->admin('forums')) return $this->can($forum);
        if (($this->user['role'] ?? '') !== 'moderator' || !$this->can($forum)) return false;
        $scopes = $this->db->all('SELECT * FROM {moderator_scopes} WHERE user_id=?', [$this->user['id']]);
        if (!$scopes) return true;
        foreach ($scopes as $scope) if ((int)$scope['forum_id'] === $forum && in_array($capability, Input::json($scope['capabilities']), true)) return true;
        return false;
    }
    public function topic(int $id, array $visited=[]): array
    {
        HttpError::check(!isset($visited[$id])&&count($visited)<20,404,'Discussion not found.');$visited[$id]=true;
        $topic = $this->db->one('SELECT t.*,f.title AS forum_title,f.is_qa,f.require_approval FROM {topics} t JOIN {forums} f ON f.id=t.forum_id WHERE t.id=?', [$id]);
        HttpError::check($topic !== null && $this->can((int)$topic['forum_id']), 404, 'Discussion not found.');
        $redirect=$this->db->one('SELECT target_id FROM {topic_redirects} WHERE old_id=?',[$id]);if($redirect&&$topic['deleted_at'])return $this->topic((int)$redirect['target_id'],$visited);
        $normal = !$topic['hidden'] && !$topic['deleted_at'] && $topic['approved'] && (!$topic['publish_at'] || $topic['publish_at'] <= Input::now());
        HttpError::check($normal || $this->moderate((int)$topic['forum_id']) || (int)$topic['author_id'] === (int)($this->user['id'] ?? 0) && !$topic['hidden'] && !$topic['deleted_at'], 404, 'Discussion not found.');
        return $topic;
    }
    public function post(int $id): array
    {
        $post = $this->db->one('SELECT * FROM {posts} WHERE id=?', [$id]);
        HttpError::check($post !== null, 404, 'Post not found.');
        $topic = $this->topic((int)$post['topic_id']);
        HttpError::check(!$post['hidden'] && !$post['deleted_at'] && $post['approved'] || $this->moderate((int)$topic['forum_id']) || (int)$post['author_id'] === (int)($this->user['id'] ?? 0) && !$post['hidden'] && !$post['deleted_at'], 404, 'Post not found.');
        return $post;
    }
    public function club(int $id): array
    {
        $club = $this->db->one('SELECT * FROM {clubs} WHERE id=?', [$id]);
        $membership = $this->user ? $this->db->one('SELECT status FROM {club_members} WHERE club_id=? AND user_id=?', [$id, $this->user['id']]) : null;
        $status = $membership['status'] ?? null;
        $joined = in_array($status, ['member', 'leader'], true);
        HttpError::check($club !== null && ($club['visibility'] !== 'private' || $joined || $status === 'invited' || $this->staff()), 404, 'Club not found.');
        return [...$club, 'membership' => $status, 'can_read' => in_array($club['visibility'], ['open', 'public', 'readonly'], true) || $joined || $this->staff(), 'can_manage' => $this->staff() || $status === 'leader'];
    }
    public function content(int $id): array
    {
        $item = $this->db->one('SELECT c.*,u.username,u.color,u.avatar_id,a.name AS filename,a.size AS filesize FROM {content} c JOIN {users} u ON u.id=c.author_id LEFT JOIN {assets} a ON a.id=c.asset_id WHERE c.id=?', [$id]);
        HttpError::check($item !== null, 404, 'Content not found.');
        $metadata = Input::json($item['metadata']);
        if (!empty($metadata['allowed_groups']) && !$this->staff() && (int)$item['author_id'] !== (int)($this->user['id'] ?? 0)) {
            $groups = $this->user ? [2, ...array_map('intval', array_column($this->db->all('SELECT group_id FROM {user_groups} WHERE user_id=?', [$this->user['id']]), 'group_id'))] : [1];
            HttpError::check((bool)array_intersect($groups, $metadata['allowed_groups']), 404, 'Content not found.');
        }
        if ($item['club_id']) HttpError::check($this->club((int)$item['club_id'])['can_read'], 404, 'Content not found.');
        HttpError::check($item['published'] && (!$item['publish_at'] || $item['publish_at'] <= Input::now()) || $this->staff() || (int)$item['author_id'] === (int)($this->user['id'] ?? 0), 404, 'Content not found.');
        return [...$item, 'metadata' => $metadata];
    }
}
