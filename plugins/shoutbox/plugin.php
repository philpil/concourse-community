<?php
declare(strict_types=1);
namespace Concourse\Extension;
use Concourse\Plugins\Context;
use Concourse\Plugins\Plugin;
use Concourse\Support\Input as I;
use Concourse\Support\HttpError as E;

final class ShoutBox implements Plugin
{
    public function register(Context $context):void
    {
        $context->block('main');$a=$context->app;
        $context->route('GET','/messages',function()use($context,$a):array{
            $settings=$context->settings();if(!$settings['guest_read'])$a->requireUser();$records=$context->records(100);$ids=array_values(array_unique(array_column($records,'author_id')));$users=[];
            if($ids)foreach($a->db->all('SELECT * FROM {users} WHERE id IN ('.$a->db->listMarks($ids).')',$ids)as$user)$users[$user['id']]=$a->publicMember($user);
            $out=[];foreach($records as$id=>$record)if(empty($record['deleted'])&&isset($users[$record['author_id']]))$out[]=['id'=>$id,...$record,'author'=>$users[$record['author_id']],'can_delete'=>(int)($a->user['id']??0)===(int)$record['author_id']||$a->access->memberStaff()];
            return ['items'=>array_reverse(array_slice($out,0,$settings['history_limit']))];
        });
        $context->route('POST','/messages',function(array $body)use($context,$a):array{
            $a->requireUser(true);E::check(!$a->needsApproval(),403,'Your posts require approval; Shout Box posting is unavailable.');$a->limit('shoutbox:'.$a->user['id'],5,60);$settings=$context->settings();$text=$a->filterBody(I::text($body['body']??null,'Message',$settings['max_length']));
            $id=sprintf('%016x',(int)(microtime(true)*1000000)).bin2hex(random_bytes(24));
            $a->db->transaction(function()use($context,$a,$id,$text):void{$context->prune(99);$context->putRecord($id,['author_id'=>(int)$a->user['id'],'body'=>$text,'created_at'=>I::now(),'deleted'=>false]);});return ['id'=>$id];
        },'member');
        $context->route('DELETE','/messages/([a-f0-9]{64})',function(array $body,array $params)use($context,$a):array{
            $record=$context->record($params[0]);E::check($record!==null,404,'Message not found.');E::check((int)$record['author_id']===(int)$a->user['id']||$a->access->memberStaff(),403,'You cannot remove this message.');$context->putRecord($params[0],[...$record,'deleted'=>true]);$a->audit('shoutbox-remove','plugin',null,$params[0]);return ['ok'=>true];
        },'member');
    }
}
