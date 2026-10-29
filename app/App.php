<?php
declare(strict_types=1);
namespace Concourse;

use Concourse\Support\HttpError;
use Concourse\Support\Input;

/** Shared request context and domain services. Roles never substitute for resource access. */
final class App
{
    public readonly ?Database $db;
    public ?array $user = null;
    public ?Access $access = null;
    public array $routes = [];
    public bool $bearer = false;
    public array $scopes = [];
    public readonly array $config;
    public ?\Concourse\Plugins\Manager $plugins = null;
    private array $avatarColors = [];
    public function __construct(?array $config = null, bool $session = true)
    {
        $path = getenv('CONCOURSE_CONFIG') ?: ROOT . '/config/local.php';
        $this->config = $config ?? (is_file($path) ? require $path : []);
        $this->db = $this->config ? new Database($this->config['database']) : null;
        if ($session && session_status() !== PHP_SESSION_ACTIVE) {
            session_cache_limiter('');ini_set('session.gc_maxlifetime','43200');
            ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
            $sessionDirectory=ROOT.'/storage/sessions/'.$this->sessionNamespace();if(!is_dir($sessionDirectory))mkdir($sessionDirectory,0700,true);session_save_path($sessionDirectory);session_name('CONCOURSEID');
            session_set_cookie_params(['lifetime' => 0, 'path' => $this->basePath() ?: '/', 'secure' => str_starts_with($this->config['base_url'] ?? '', 'https://') || ($_SERVER['HTTPS'] ?? '') === 'on', 'httponly' => true, 'samesite' => 'Lax']);
            session_start();
        }
        if ($session) $_SESSION['csrf'] ??= Input::token();
        if ($this->db && $session) {
            $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
            if (preg_match('/^Bearer ([a-f0-9]{64})$/D', $authorization, $match)) {
                $token = $this->db->one('SELECT * FROM {api_tokens} WHERE token_hash=?', [hash('sha256', $match[1])]);
                if ($token) { $this->user = $this->db->one('SELECT * FROM {users} WHERE id=?', [$token['user_id']]); $this->bearer = true; $this->scopes = Input::json($token['scopes']); $this->db->update('api_tokens', ['last_used_at' => Input::now()], 'id=?', [$token['id']]); }
            } elseif (isset($_SESSION['user_id'])) {
                $candidate = $this->db->one('SELECT * FROM {users} WHERE id=?', [$_SESSION['user_id']]);
                if ($candidate && (int)$candidate['auth_epoch'] === (int)($_SESSION['auth_epoch'] ?? 0) && time()-(int)($_SESSION['authenticated_at']??0)<=43200 && time()-(int)($_SESSION['last_seen_at']??0)<=1800) {$this->user = $candidate;$_SESSION['last_seen_at']=time();}else{unset($_SESSION['user_id'],$_SESSION['auth_epoch']);}
            }
            if ($this->user && ($this->user['banned'] || $this->user['suspended_until'] && $this->user['suspended_until'] > Input::now())) $this->user = null;
            $this->access = new Access($this->db, $this->user);
        }
    }
    public function sessionNamespace(): string
    {
        return hash('sha256',$this->config['app_key']??(getenv('CONCOURSE_CONFIG')?:ROOT.'/config/local.php'));
    }
    public function basePath(): string
    {
        if($this->config)return rtrim(parse_url($this->config['base_url'],PHP_URL_PATH)?:'','/');
        $directory=str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php'));
        return in_array($directory,['/','.'],true)?'':rtrim($directory,'/');
    }
    public function setting(string $key, string $fallback = ''): string { return $this->db ? (string)($this->db->scalar('SELECT value FROM {settings} WHERE setting_key=?', [$key]) ?: $fallback) : $fallback; }
    public function set(string $key, mixed $value): void { $this->db->upsert('settings', ['setting_key' => $key, 'value' => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string)$value], ['setting_key']); }
    public function requireUser(bool $posting = false): array
    {
        HttpError::check($this->user !== null, 401, 'Please sign in to continue.');
        if ($posting) {
            HttpError::check(!$this->user['posting_until'] || $this->user['posting_until'] <= Input::now(), 403, 'Your posting privileges are temporarily restricted.');
            HttpError::check($this->setting('require_verification', 'false') !== 'true' || (bool)$this->user['verified'], 403, 'Verify your email address before posting.');
        }
        return $this->user;
    }
    public function requireStaff(): void { $this->requireUser(); HttpError::check($this->access->staff()||$this->access->forumStaff(), 403, 'Staff access required.'); }
    public function needsApproval(): bool
    {
        return $this->user && ($this->user['approval_required'] || (int)$this->db->scalar('SELECT COALESCE(SUM(points),0) FROM {warnings} WHERE user_id=? AND (expires_at IS NULL OR expires_at>?)',[$this->user['id'],Input::now()])>=3);
    }
    public function filterBody(string $body): string
    {
        foreach(array_slice(preg_split('/\r?\n/',$this->setting('word_filter')),0,100)as$line){$parts=explode('=',$line,2);$word=trim($parts[0]);if($word==='')continue;$replacement=trim($parts[1]??str_repeat('*',mb_strlen($word)));$body=preg_replace_callback('/(?<![\p{L}\p{N}])'.preg_quote($word,'/').'(?![\p{L}\p{N}])/ui',static fn():string=>$replacement,$body);}
        return $body;
    }
    public function requireAdmin(string $section): void { $this->requireUser(); HttpError::check($this->access->admin($section), 403, 'You do not have permission to administer this area.'); }
    public function interactive(): void { HttpError::check(!$this->bearer, 403, 'Use an interactive account session for this operation.'); }
    public function signIn(array $user): array
    {
        session_regenerate_id(true); $_SESSION = ['user_id' => (int)$user['id'], 'auth_epoch' => (int)$user['auth_epoch'], 'csrf' => Input::token(), 'authenticated_at'=>time(), 'last_seen_at'=>time()];
        $this->user = $user; $this->access = new Access($this->db, $user);
        return ['user' => $this->publicMember($user), 'csrf' => $_SESSION['csrf']];
    }
    public function revokeCredentials(int $id): void
    {
        $this->db->run('UPDATE {users} SET auth_epoch=auth_epoch+1 WHERE id=?',[$id]);
        $this->db->run('DELETE FROM {api_tokens} WHERE user_id=?',[$id]);
        $this->db->run('UPDATE {auth_tokens} SET used_at=? WHERE user_id=? AND used_at IS NULL',[Input::now(),$id]);
    }
    public function restriction(array $user): ?array
    {
        if(!$user['banned']&&(!$user['suspended_until']||$user['suspended_until']<=Input::now()))return null;
        $record=$this->db->one("SELECT action,detail FROM {audit_log} WHERE entity='user' AND entity_id=? AND action IN ('block-user','unblock-user') ORDER BY id DESC LIMIT 1",[$user['id']]);
        $detail=$record&&$record['action']==='block-user'?Input::json($record['detail']):[];
        if($detail&&($user['banned']?($detail['kind']??'')!=='permanent':($detail['until']??null)!==$user['suspended_until']))$detail=[];
        if(!$detail&&!$user['banned']){$warning=$this->db->one('SELECT reason FROM {warnings} WHERE user_id=? AND (expires_at IS NULL OR expires_at>?) ORDER BY id DESC LIMIT 1',[$user['id'],Input::now()]);if($warning)$detail=['reason'=>$warning['reason']];}
        return ['permanent'=>(bool)$user['banned'],'until'=>$user['banned']?null:$user['suspended_until'],'reason'=>$detail['reason']??'Please contact the forum administrators.'];
    }
    public function restrictionMessage(array $restriction): string
    {
        return ($restriction['permanent']?'Your account has been permanently blocked.':'Your account is blocked until '.$restriction['until'].' (UTC).').' Reason: '.$restriction['reason'];
    }
    public function consumeChallenge(string $key,int $expires): bool
    {
        try{$this->db->insert('rate_limits',['bucket'=>hash('sha256',$key),'hits'=>1,'expires_at'=>$expires]);return true;}
        catch(\PDOException $error){if(in_array((string)$error->getCode(),['23000','23505'],true))return false;throw $error;}
    }
    public static function publicUser(array $user): array
    {
        return array_intersect_key($user, array_flip(['id','username','role','bio','location','signature','color','avatar_id','cover_id','created_at']));
    }
    public function publicMember(array $user): array { return $this->avatarData(self::publicUser($user)); }
    /** Public avatar preference, cached per member for this request. Null inherits the theme. */
    public function avatarData(array $row,string $idKey='id'): array
    {
        $id=(int)($row[$idKey]??0);
        if(!array_key_exists($id,$this->avatarColors))$this->avatarColors[$id]=Input::json($this->setting('user_avatar_'.$id,'{}'))['color']??null;
        return [...$row,'avatar_color'=>$this->avatarColors[$id]];
    }
    public function setAvatarColor(?string $color): void
    {
        if($color!==null)$color=Input::color($color);
        $id=(int)$this->requireUser()['id'];$this->set('user_avatar_'.$id,['color'=>$color]);$this->avatarColors[$id]=$color;
    }
    public function audit(string $action, string $entity, ?int $id = null, string $detail = ''): void
    {
        $this->db->insert('audit_log', ['actor_id' => $this->user['id'] ?? null, 'action' => $action, 'entity' => $entity, 'entity_id' => $id, 'detail' => $detail]);
    }
    public function limit(string $key, int $max, int $seconds = 60): void
    {
        $bucket=hash('sha256',$key);$time=time();
        if($this->db->driver==='mysql')$this->db->run('INSERT INTO {rate_limits}(bucket,hits,expires_at) VALUES(?,1,?) ON DUPLICATE KEY UPDATE hits=IF(expires_at<?,1,hits+1),expires_at=IF(expires_at<?,?,expires_at)',[$bucket,$time+$seconds,$time,$time,$time+$seconds]);
        else $this->db->run('INSERT INTO {rate_limits}(bucket,hits,expires_at) VALUES(?,1,?) ON CONFLICT(bucket) DO UPDATE SET hits=CASE WHEN expires_at<? THEN 1 ELSE hits+1 END,expires_at=CASE WHEN expires_at<? THEN ? ELSE expires_at END',[$bucket,$time+$seconds,$time,$time,$time+$seconds]);
        HttpError::check((int)$this->db->scalar('SELECT hits FROM {rate_limits} WHERE bucket=?',[$bucket])<=$max,429,'Too many requests. Please try again shortly.');
    }
    public function notify(int $user, string $text, string $href, string $kind = 'reply'): void
    {
        $prefs = $this->db->one('SELECT * FROM {notification_preferences} WHERE user_id=?', [$user]);
        if (!$prefs || $prefs['in_app']) $this->db->insert('notifications', ['user_id' => $user, 'kind' => $kind, 'text' => $text, 'href' => $href]);
        $recipient = $this->db->one('SELECT * FROM {users} WHERE id=?', [$user]);
        if ($prefs && $prefs['email'] && $recipient && $recipient['verified']) $this->mail($recipient['email'], $this->setting('name', 'Community') . ': new activity', $text . "\n\n" . $this->config['base_url'] . '/' . $href);
    }
    public function mail(string $recipient, string $subject, string $body): void
    {
        $this->db->insert('mail_queue', ['recipient' => $recipient, 'subject' => $subject, 'body' => $body]);
    }
    public function award(int $id): void
    {
        $posts = (int)$this->db->scalar('SELECT COUNT(*) FROM {posts} WHERE author_id=? AND hidden=0 AND approved=1 AND deleted_at IS NULL', [$id]);
        $reputation = (int)$this->db->scalar('SELECT COUNT(*) FROM {reactions} r JOIN {posts} p ON p.id=r.post_id WHERE p.author_id=? AND p.hidden=0 AND p.approved=1 AND p.deleted_at IS NULL', [$id]);
        $user = $this->db->one('SELECT created_at FROM {users} WHERE id=?', [$id]);
        $days = $user ? (int)floor((time() - strtotime($user['created_at'])) / 86400) : 0;
        foreach ($this->db->all('SELECT * FROM {groups} WHERE id>4') as $group) {
            if (!(int)$group['min_posts'] && !(int)$group['min_reputation'] && !(int)$group['min_days']) continue;
            if ($posts >= (int)$group['min_posts'] && $reputation >= (int)$group['min_reputation'] && $days >= (int)$group['min_days'] && !$this->db->one('SELECT * FROM {user_groups} WHERE user_id=? AND group_id=?', [$id,$group['id']])) $this->db->insert('user_groups', ['user_id'=>$id,'group_id'=>$group['id'],'automatic'=>1]);
        }
        (new \Concourse\Support\Recognition($this))->award($id);
    }
    public function route(string $method, string $pattern, callable $handler, string $permission = ''): void
    {
        $this->routes[] = [$method, '~^' . $pattern . '$~D', $handler, $permission];
    }
    public function dispatch(string $method, string $path, array $body = [], array $query = []): mixed
    {
        foreach ($this->routes as [$verb, $pattern, $handler, $permission]) if ($verb === $method && preg_match($pattern, $path, $matches)) {
            if ($permission === 'member') $this->requireUser();
            elseif ($permission === 'staff') $this->requireStaff();
            elseif (str_starts_with($permission, 'admin:')) $this->requireAdmin(substr($permission, 6));
            return $handler($body, array_slice($matches, 1), $query);
        }
        throw new HttpError(404, 'Endpoint not found.');
    }
}
