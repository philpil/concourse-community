<?php
declare(strict_types=1);
namespace Concourse\Extension;
use Concourse\Plugins\Context;
use Concourse\Plugins\Plugin;
use Concourse\Support\Input as I;
use Concourse\Support\HttpError as E;

final class AnnouncementBanners implements Plugin
{
    public function register(Context $c):void
    {
        $a=$c->app;
        $c->route('GET','/banners',function()use($c,$a):array{
            $items=[];$now=I::now();$groups=$a->user?[2,...array_column($a->db->all('SELECT group_id FROM {user_groups} WHERE user_id=?',[$a->user['id']]),'group_id')]:[1];if($a->access->admin('forums')||$a->access->globalModerator())$groups[]=3;
            foreach($c->records(20)as$id=>$banner){
                if(!$banner['enabled']||$banner['starts_at']&&$banner['starts_at']>$now||$banner['ends_at']&&$banner['ends_at']<=$now)continue;
                if($banner['audience']==='members'&&!$a->user||$banner['audience']==='guests'&&$a->user||$banner['audience']==='staff'&&!$a->access->staff())continue;
                if($banner['groups']&&!array_intersect($groups,$banner['groups']))continue;
                $items[]=['id'=>$id,'revision'=>$banner['revision'],'title'=>$banner['title'],'body'=>$banner['body'],'style'=>$banner['style'],'dismissible'=>$banner['dismissible'],'homepage_only'=>$banner['homepage_only']];
            }return ['items'=>$items];
        });
        $c->route('GET','/admin',fn():array=>['items'=>array_map(static fn($id,$row)=>['id'=>$id,...$row],array_keys($c->records(20)),array_values($c->records(20))),'groups'=>$a->db->all('SELECT id,name FROM {groups} ORDER BY id')],'admin:system');
        $save=function(array $b,?string $id)use($c,$a):array{
            $row=['title'=>I::text($b['title']??null,'Banner title',120),'body'=>I::text($b['body']??null,'Banner text',2000),'audience'=>I::choice($b['audience']??'everyone',['everyone','guests','members','staff']),'style'=>I::choice($b['style']??'info',['info','success','warning']),'revision'=>I::token()];
            foreach(['enabled','dismissible','homepage_only']as$key){E::check(is_bool($b[$key]??null),400,'Banner switches must be booleans.');$row[$key]=$b[$key];}
            foreach(['starts_at','ends_at']as$key){$value=$b[$key]??null;$row[$key]=$value===null||$value===''?null:I::date($value);}
            E::check(!$row['starts_at']||!$row['ends_at']||$row['ends_at']>$row['starts_at'],400,'The banner must end after it starts.');
            E::check(is_array($b['groups']??[])&&array_is_list($b['groups']??[])&&count($b['groups']??[])<=30,400,'Choose up to 30 groups.');$row['groups']=[];
            foreach($b['groups']??[]as$group){$group=I::id($group);E::check($a->db->one('SELECT id FROM {groups} WHERE id=?',[$group])!==null,400,'Unknown group.');$row['groups'][]=$group;}
            $id=$a->db->transaction(function()use($c,$a,$row,$id):string{
                $a->db->run('UPDATE {settings} SET value=value WHERE setting_key=?',['plugin_announcements_state']);
                if($id)E::check($c->record($id)!==null,404,'Banner not found.');else E::check(count($c->records(20))<20,400,'Use at most 20 banners. Edit an existing banner to reuse it.');
                $id??=sprintf('%016x',(int)(microtime(true)*1000000)).bin2hex(random_bytes(8));$c->putRecord($id,$row);$a->audit('announcement-save','plugin',null,$id);return $id;
            });return ['id'=>$id];
        };
        $c->route('POST','/admin',fn(array $b):array=>$save($b,null),'admin:system');
        $c->route('PATCH','/admin/([a-f0-9]{32})',fn(array $b,array $p):array=>$save($b,$p[0]),'admin:system');
    }
}
