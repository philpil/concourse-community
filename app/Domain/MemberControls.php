<?php
declare(strict_types=1);
namespace Concourse\Domain;
use Concourse\App;
use Concourse\Access;
use Concourse\Support\Input as I;
use Concourse\Support\HttpError as E;

final class MemberControls
{
    public function __construct(private readonly App $app){}
    public function register():void
    {
        $a=$this->app;$db=$a->db;
        $a->route('GET','/api/admin/users/(\d+)/control',function(array $b,array $p)use($a,$db):array{
            $u=$db->one('SELECT * FROM {users} WHERE id=?',[(int)$p[0]]);E::check($u!==null,404,'Member not found.');
            $history=$db->all("SELECT l.action,l.detail,l.created_at,u.username AS moderator FROM {audit_log} l LEFT JOIN {users} u ON u.id=l.actor_id WHERE l.entity='user' AND l.entity_id=? AND l.action IN ('block-user','unblock-user') ORDER BY l.id DESC LIMIT 40",[$u['id']]);
            foreach($history as&$h)$h['detail']=I::json($h['detail']);
            return ['member'=>[...$a->publicMember($u),'is_owner'=>(bool)$u['is_owner']],'restriction'=>$a->restriction($u),'can_restrict'=>!$u['is_owner']&&(int)$u['id']!==(int)$a->user['id']&&($u['role']!=='admin'||$a->user['is_owner']),'history'=>$history];
        },'admin:members');
        $a->route('POST','/api/admin/users/(\d+)/restriction',function(array $b,array $p)use($a,$db):array{
            $a->interactive();$id=(int)$p[0];$action=I::choice($b['action']??null,['temporary','permanent','lift']);$reason=I::text($b['reason']??null,'Reason',2000,5);
            $hours=$action==='temporary'?I::id($b['hours']??24,'Hours',1,8760):null;
            E::check($id!==(int)$a->user['id'],403,'You cannot block your own account.');
            return $db->transaction(function()use($a,$db,$id,$action,$reason,$hours):array{
                $db->run('UPDATE {users} SET auth_epoch=auth_epoch WHERE id=?',[$a->user['id']]);
                $actor=$db->one('SELECT * FROM {users} WHERE id=?',[$a->user['id']]);
                E::check($actor&&(new Access($db,$actor))->admin('members')&&(int)$actor['auth_epoch']===(int)$a->user['auth_epoch']&&!$a->restriction($actor),403,'Your member administration permission has changed.');
                $db->run('UPDATE {users} SET auth_epoch=auth_epoch WHERE id=?',[$id]);
                $u=$db->one('SELECT * FROM {users} WHERE id=?',[$id]);E::check($u!==null,404,'Member not found.');
                E::check(!$u['is_owner'],403,'The owner cannot be blocked.');E::check($u['role']!=='admin'||$actor['is_owner'],403,'Only the owner can block another administrator.');
                $until=$hours?gmdate('Y-m-d\TH:i:s\Z',time()+$hours*3600):null;
                $db->update('users',['banned'=>(int)($action==='permanent'),'suspended_until'=>$until],'id=?',[$id]);$a->revokeCredentials($id);
                $a->audit($action==='lift'?'unblock-user':'block-user','user',$id,json_encode(['kind'=>$action,'reason'=>$reason,'until'=>$until],JSON_THROW_ON_ERROR));
                $a->notify($id,$action==='lift'?'Your account block was lifted. Reason: '.$reason:'Your account was blocked. Reason: '.$reason,'#/settings','moderation');
                return ['ok'=>true,'restriction'=>$a->restriction($db->one('SELECT * FROM {users} WHERE id=?',[$id]))];
            });
        },'admin:members');
    }
}
