<?php
declare(strict_types=1);
namespace Concourse\Domain;

use Concourse\App;
use Concourse\Installer;
use Concourse\Support\HttpError as E;
use Concourse\Support\Input as I;
use Concourse\Support\Totp;

final class Accounts
{
    public function __construct(private readonly App $app) {}
    public function register(): void
    {
        $a=$this->app;
        $a->route('GET','/api/session',function()use($a):array {
            if(!$a->db)Installer::token();
            return ['user'=>$a->user?[...$a->publicMember($a->user),'is_owner'=>(bool)$a->user['is_owner'],'moderation'=>(bool)($a->access->staff()||$a->access->forumStaff()),'content_staff'=>$a->access->staff(),'forum_staff'=>$a->access->forumStaff(),'admin_permissions'=>I::json($a->user['admin_permissions'])]:null,'preferences'=>$a->user?$a->db->one('SELECT * FROM {notification_preferences} WHERE user_id=?',[$a->user['id']]):null,'csrf'=>$_SESSION['csrf'],'installed'=>$a->db!==null,'setup_token_required'=>true,'requirements'=>!$a->db?Installer::requirements():[], 'settings'=>['name'=>$a->setting('name','Concourse'),'tagline'=>$a->setting('tagline','A place for good conversations.'),'accent'=>$a->setting('accent','#137f8d'),'registration'=>$a->setting('registration','true')==='true','announcement'=>$a->setting('announcement'),'verification_required'=>$a->setting('require_verification','false')==='true','mail_enabled'=>(bool)getenv('SMTP_HOST'),'reactions'=>I::json($a->setting('reaction_types','["like","thanks","insightful","celebrate"]')),'language'=>(new \Concourse\Support\Languages($a))->selected(),'languages'=>(new \Concourse\Support\Languages($a))->listing(),'theme'=>(new \Concourse\Support\Appearance($a))->get(),'plugins'=>$a->plugins?->client()??[],'menus'=>$a->db?(new \Concourse\Support\Navigation($a))->visible():null]];
        });
        $a->route('POST','/api/install/test',function(array $b)use($a):array { E::check($a->db===null,409,'Already installed.');return Installer::test($b); });
        $a->route('POST','/api/setup',function(array $b)use($a):array {E::check($a->db===null,409,'Already installed.');$result=Installer::install($b);session_write_close();$installed=new App();return [...$result,...$installed->signIn($installed->db->one('SELECT * FROM {users} WHERE id=?',[$result['user_id']]))];});
        if(!$a->db)return;
        $db=$a->db;
        $a->route('POST','/api/auth/register',function(array $b)use($a,$db):array {
            E::check(empty($b['website']),400,'Registration could not be completed.');
            E::check($a->setting('registration','true')==='true',403,'Registration is closed.');
            $a->limit('register:'.($_SERVER['REMOTE_ADDR']??'cli'),5,3600);
            $id=$db->insert('users',['username'=>I::username($b['username']??null),'email'=>I::email($b['email']??null),'password_hash'=>password_hash(I::password($b['password']??null),PASSWORD_DEFAULT)]);
            $user=$db->one('SELECT * FROM {users} WHERE id=?',[$id]);$this->sendToken($user,'verify');
            return $a->signIn($user);
        });
        $a->route('POST','/api/auth/login',function(array $b)use($a,$db):array {
            $identity=I::text($b['identity']??null,'Username or email',254);
            $a->limit('login-ip:'.($_SERVER['REMOTE_ADDR']??'cli'),25,900);$a->limit('login-user:'.mb_strtolower($identity),12,900);
            $user=$db->one('SELECT * FROM {users} WHERE LOWER(username)=? OR LOWER(email)=?',[mb_strtolower($identity),mb_strtolower($identity)]);
            $valid=password_verify(is_string($b['password']??null)?$b['password']:'', $user['password_hash']??'$2y$10$WUUekDRBUpjzhsyVh9UFKejn1qGWHuQceAuLd5oLSG8mzIq2TnM2K');
            E::check($valid&&$user,401,'The login details could not be verified.');
            if($user['mfa_secret'])E::check($this->mfa($user,$b['code']??''),403,'A valid authenticator or recovery code is required.');
            $restriction=$a->restriction($user);E::check($restriction===null,403,$restriction?$a->restrictionMessage($restriction):'Account blocked.');
            if(password_needs_rehash($user['password_hash'],PASSWORD_DEFAULT))$db->update('users',['password_hash'=>password_hash($b['password'],PASSWORD_DEFAULT)],'id=?',[$user['id']]);
            return $a->signIn($user);
        });
        $a->route('POST','/api/auth/logout',function()use($a):array {$a->interactive();$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=I::token();return ['csrf'=>$_SESSION['csrf']];},'member');
        $a->route('POST','/api/auth/forgot',function(array $b)use($a,$db):array {
            $a->limit('forgot:'.($_SERVER['REMOTE_ADDR']??'cli'),5,900);$email=I::email($b['email']??null);
            $user=$db->one('SELECT * FROM {users} WHERE LOWER(email)=?',[$email]);if($user&&!$user['banned'])$this->sendToken($user,'reset');
            return ['ok'=>true,'message'=>'If that account exists, recovery instructions have been queued for email delivery.'];
        });
        $a->route('POST','/api/auth/reset',function(array $b)use($a,$db):array {
            $a->limit('reset:'.($_SERVER['REMOTE_ADDR']??'cli'),15,900);
            $token=$this->token($b['token']??null,'reset');$user=$db->one('SELECT * FROM {users} WHERE id=?',[$token['user_id']]);
            E::check(!$user['mfa_secret']||$this->mfa($user,$b['code']??''),403,'A valid authenticator or recovery code is required.');
            $hash=password_hash(I::password($b['password']??null),PASSWORD_DEFAULT);
            $db->transaction(function()use($a,$db,$token,$hash):void {$changed=$db->run('UPDATE {auth_tokens} SET used_at=? WHERE id=? AND used_at IS NULL',[I::now(),$token['id']])->rowCount();E::check($changed===1,400,'This link has already been used.');$db->update('users',['password_hash'=>$hash],'id=?',[$token['user_id']]);$a->revokeCredentials((int)$token['user_id']);});
            return ['ok'=>true];
        });
        $a->route('POST','/api/auth/verify',function(array $b)use($db):array {$token=$this->token($b['token']??null,'verify');$db->transaction(function()use($db,$token):void {E::check($db->run('UPDATE {auth_tokens} SET used_at=? WHERE id=? AND used_at IS NULL',[I::now(),$token['id']])->rowCount()===1,400,'This link has already been used.');$db->update('users',['verified'=>1],'id=?',[$token['user_id']]);});return ['ok'=>true];});
        $a->route('POST','/api/me/verify',function()use($a):array {$a->limit('verify:'.$a->user['id'],3,3600);$this->sendToken($a->user,'verify');return ['ok'=>true];},'member');
        $a->route('GET','/api/me',function()use($a,$db):array {
            return [...$a->publicMember($a->user),'email'=>$a->user['email'],'verified'=>(bool)$a->user['verified'],'mfa_enabled'=>(bool)$a->user['mfa_secret'],'event_reminder'=>(new \Concourse\Support\EventReminders($a))->preference((int)$a->user['id']),'preferences'=>$db->one('SELECT * FROM {notification_preferences} WHERE user_id=?',[$a->user['id']])?:['in_app'=>1,'email'=>0,'digest'=>'off','browser'=>0],'warnings'=>$db->all('SELECT id,reason,points,expires_at,acknowledged_at,created_at FROM {warnings} WHERE user_id=? ORDER BY id DESC',[$a->user['id']]),'ignored'=>$db->all('SELECT u.id,u.username FROM {users} u JOIN {ignored_users} i ON i.target_id=u.id WHERE i.user_id=?',[$a->user['id']])];
        },'member');
        $a->route('PATCH','/api/me',function(array $b)use($a,$db):array {
            $update=[];foreach(['bio'=>2000,'location'=>100,'signature'=>1000]as$key=>$max)if(array_key_exists($key,$b))$update[$key]=I::text($b[$key],$key,$max,0);
            $avatarColor=array_key_exists('avatar_color',$b)?($b['avatar_color']===null?null:I::color($b['avatar_color'])):null;
            foreach(['avatar_id','cover_id'] as $key)if(array_key_exists($key,$b)){
                $id=$b[$key]?I::id($b[$key]):null;
                if($id){$asset=$db->one('SELECT * FROM {assets} WHERE id=? AND owner_id=?',[$id,$a->user['id']]);E::check($asset&&str_starts_with($asset['mime'],'image/'),400,'Select one of your uploaded images.');}$update[$key]=$id;
            }
            $db->transaction(function()use($a,$db,$update,$b,$avatarColor):void{if($update)$db->update('users',$update,'id=?',[$a->user['id']]);if(array_key_exists('avatar_color',$b))$a->setAvatarColor($avatarColor);});return $a->publicMember($db->one('SELECT * FROM {users} WHERE id=?',[$a->user['id']]));
        },'member');
        $a->route('PATCH','/api/me/preferences',function(array $b)use($a,$db):array {$prefs=['user_id'=>$a->user['id'],'in_app'=>(int)(($b['in_app']??true)===true),'email'=>(int)(($b['email']??false)===true),'digest'=>I::choice($b['digest']??'off',['off','daily','weekly']),'browser'=>(int)(($b['browser']??false)===true)];$db->upsert('notification_preferences',$prefs,['user_id']);return ['ok'=>true];},'member');
        $a->route('POST','/api/me/password',function(array $b)use($a,$db):array {
            $a->interactive();$a->limit('password:'.$a->user['id'],5,900);E::check(is_string($b['current_password']??null)&&password_verify($b['current_password'],$a->user['password_hash']),403,'Current password is incorrect.');
            $hash=password_hash(I::password($b['password']??null),PASSWORD_DEFAULT);$db->transaction(function()use($a,$db,$hash):void{E::check($db->run('UPDATE {users} SET password_hash=? WHERE id=? AND password_hash=? AND auth_epoch=?',[$hash,$a->user['id'],$a->user['password_hash'],$a->user['auth_epoch']])->rowCount()===1,403,'Account security changed. Sign in again.');$a->revokeCredentials((int)$a->user['id']);});
            return $a->signIn($db->one('SELECT * FROM {users} WHERE id=?',[$a->user['id']]));
        },'member');
        $a->route('POST','/api/me/mfa/setup',function(array $b)use($a,$db):array {
            $a->interactive();$a->limit('mfa:'.$a->user['id'],5,900);E::check(is_string($b['password']??null)&&password_verify($b['password'],$a->user['password_hash']),403,'Password is incorrect.');E::check(!$a->user['mfa_secret'],409,'Disable existing two-factor authentication with a valid code before replacing it.');
            $secret=Totp::secret();$db->update('users',['mfa_pending'=>Totp::encrypt($secret,$a->config['app_key'])],'id=?',[$a->user['id']]);
            return ['secret'=>$secret,'uri'=>'otpauth://totp/'.rawurlencode($a->setting('name').':'.$a->user['username']).'?secret='.$secret.'&issuer='.rawurlencode($a->setting('name')).'&digits=6&period=30'];
        },'member');
        $a->route('POST','/api/me/mfa/enable',function(array $b)use($a,$db):array {
            $a->interactive();$a->limit('mfa:'.$a->user['id'],5,900);E::check(!$a->user['mfa_secret'],409,'Two-factor authentication is already enabled.');E::check((bool)$a->user['mfa_pending'],400,'Start two-factor setup first.');$secret=Totp::decrypt($a->user['mfa_pending'],$a->config['app_key']);E::check(Totp::verify($secret,$b['code']??''),400,'Authenticator code is incorrect.');
            $counter=Totp::counter($secret,$b['code']??'');$codes=[];$db->transaction(function()use($a,$db,&$codes,$secret,$counter):void {E::check($counter!==null&&$a->consumeChallenge('totp:'.$a->user['id'].':'.hash('sha256',$secret).':'.$counter,($counter+3)*30),403,'This authenticator code has already been used.');$db->run('DELETE FROM {mfa_recovery} WHERE user_id=?',[$a->user['id']]);for($i=0;$i<10;$i++){$code=bin2hex(random_bytes(6));$codes[]=$code;$db->insert('mfa_recovery',['user_id'=>$a->user['id'],'code_hash'=>hash('sha256',$code)]);}E::check($db->run('UPDATE {users} SET mfa_secret=?,mfa_pending=NULL WHERE id=? AND mfa_pending=? AND mfa_secret IS NULL AND auth_epoch=?',[$a->user['mfa_pending'],$a->user['id'],$a->user['mfa_pending'],$a->user['auth_epoch']])->rowCount()===1,409,'Two-factor setup changed. Start again.');$a->revokeCredentials((int)$a->user['id']);});
            return [...$a->signIn($db->one('SELECT * FROM {users} WHERE id=?',[$a->user['id']])),'recovery_codes'=>$codes];
        },'member');
        $a->route('POST','/api/me/mfa/disable',function(array $b)use($a,$db):array {$a->interactive();$a->limit('mfa:'.$a->user['id'],5,900);E::check(is_string($b['password']??null)&&password_verify($b['password'],$a->user['password_hash'])&&$this->mfa($a->user,$b['code']??''),403,'Password and authenticator/recovery code are required.');$db->transaction(function()use($a,$db):void{$db->update('users',['mfa_secret'=>null,'mfa_pending'=>null],'id=?',[$a->user['id']]);$db->run('DELETE FROM {mfa_recovery} WHERE user_id=?',[$a->user['id']]);$a->revokeCredentials((int)$a->user['id']);});return [...$a->signIn($db->one('SELECT * FROM {users} WHERE id=?',[$a->user['id']])),'ok'=>true];},'member');
        $a->route('POST','/api/me/ignore',function(array $b)use($a,$db):array {
            $id=I::id($b['user_id']??null);E::check($id!==(int)$a->user['id'],400,'You cannot ignore yourself.');$target=$db->one('SELECT id,role FROM {users} WHERE id=?',[$id]);E::check($target!==null,404,'Member not found.');E::check($target['role']==='member',400,'Staff accounts cannot be ignored.');
            $exists=$db->one('SELECT * FROM {ignored_users} WHERE user_id=? AND target_id=?',[$a->user['id'],$id]);if($exists)$db->run('DELETE FROM {ignored_users} WHERE user_id=? AND target_id=?',[$a->user['id'],$id]);else$db->insert('ignored_users',['user_id'=>$a->user['id'],'target_id'=>$id]);return ['active'=>!$exists];
        },'member');
        $a->route('POST','/api/me/warnings/(\d+)/acknowledge',function(array $b,array $p)use($a,$db):array {$db->update('warnings',['acknowledged_at'=>I::now()],'id=? AND user_id=?',[(int)$p[0],$a->user['id']]);return ['ok'=>true];},'member');
        $a->route('GET','/api/me/export',function()use($a,$db):array {$a->interactive();return ['profile'=>[...$a->publicMember($a->user),'email'=>$a->user['email']],'posts'=>$db->all('SELECT id,topic_id,body,created_at,edited_at FROM {posts} WHERE author_id=?',[$a->user['id']]),'content'=>$db->all('SELECT id,kind,title,body,created_at FROM {content} WHERE author_id=?',[$a->user['id']]),'generated_at'=>I::now()];},'member');
        $a->route('GET','/api/me/tokens',fn():array=>['items'=>$db->all('SELECT id,name,scopes,last_used_at,created_at FROM {api_tokens} WHERE user_id=?',[$a->requireUser()['id']])],'member');
        $a->route('POST','/api/me/tokens',function(array $b)use($a,$db):array {$a->interactive();$a->limit('tokens:'.$a->user['id'],10,3600);$scopes=$b['scopes']??['read'];E::check(is_array($scopes)&&!array_diff($scopes,['read','write']),400,'Invalid API scopes.');$token=I::token();$id=$db->transaction(function()use($a,$db,$b,$token,$scopes):int{$db->run('UPDATE {users} SET auth_epoch=auth_epoch WHERE id=?',[$a->user['id']]);$fresh=$db->one('SELECT auth_epoch FROM {users} WHERE id=?',[$a->user['id']]);E::check($fresh&&(int)$fresh['auth_epoch']===(int)$a->user['auth_epoch'],403,'Account security changed. Sign in again.');return $db->insert('api_tokens',['user_id'=>$a->user['id'],'name'=>I::text($b['name']??null,'Token name',100),'token_hash'=>hash('sha256',$token),'scopes'=>json_encode(array_values(array_unique($scopes)))]);});return ['id'=>$id,'token'=>$token];},'member');
        $a->route('DELETE','/api/me/tokens/(\d+)',function(array $b,array $p)use($a,$db):array {$a->interactive();$db->run('DELETE FROM {api_tokens} WHERE id=? AND user_id=?',[(int)$p[0],$a->user['id']]);return ['ok'=>true];},'member');
        $a->route('PATCH','/api/me/event-reminders',function(array $b)use($a):array{(new \Concourse\Support\EventReminders($a))->save((int)$a->user['id'],$b['lead']??null);return ['ok'=>true];},'member');
        $a->route('GET','/api/notifications',function()use($a,$db):array{(new \Concourse\Support\EventReminders($a))->run((int)$a->user['id']);return ['items'=>$db->all('SELECT * FROM {notifications} WHERE user_id=? ORDER BY id DESC LIMIT 50',[$a->requireUser()['id']]),'unread'=>(int)$db->scalar('SELECT COUNT(*) FROM {notifications} WHERE user_id=? AND read_at IS NULL',[$a->user['id']])];},'member');
        $a->route('POST','/api/notifications/read',function()use($a,$db):array {$db->run('UPDATE {notifications} SET read_at=? WHERE user_id=? AND read_at IS NULL',[I::now(),$a->user['id']]);return ['ok'=>true];},'member');
    }
    private function sendToken(array $user,string $purpose):void
    {
        $a=$this->app;$token=I::token();$a->db->run('UPDATE {auth_tokens} SET used_at=? WHERE user_id=? AND purpose=? AND used_at IS NULL',[I::now(),$user['id'],$purpose]);
        $a->db->insert('auth_tokens',['user_id'=>$user['id'],'token_hash'=>hash('sha256',$token),'purpose'=>$purpose,'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+($purpose==='reset'?1800:86400))]);
        $url=$a->config['base_url'].'/#/'.($purpose==='reset'?'reset':'verify').'?token='.$token;
        $a->mail($user['email'],$purpose==='reset'?'Reset your forum password':'Verify your forum email',"Open this link to ".($purpose==='reset'?'reset your password':'verify your email').":\n$url\n\nIf you did not request this, ignore this email.");
    }
    private function token(mixed $value,string $purpose):array
    {
        E::check(is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1,400,'Invalid or expired link.');
        $token=$this->app->db->one('SELECT * FROM {auth_tokens} WHERE token_hash=? AND purpose=? AND used_at IS NULL AND expires_at>?',[hash('sha256',$value),$purpose,I::now()]);E::check($token!==null,400,'Invalid or expired link.');return $token;
    }
    private function mfa(array $user,mixed $code):bool
    {
        if(!$user['mfa_secret'])return false;
        $secret=Totp::decrypt($user['mfa_secret'],$this->app->config['app_key']);$counter=Totp::counter($secret,$code);if($counter!==null)return $this->app->consumeChallenge('totp:'.$user['id'].':'.hash('sha256',$secret).':'.$counter,($counter+3)*30);
        if(!is_string($code))return false;
        return $this->app->db->run('DELETE FROM {mfa_recovery} WHERE user_id=? AND code_hash=?',[$user['id'],hash('sha256',$code)])->rowCount()===1;
    }
}
