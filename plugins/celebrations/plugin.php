<?php
declare(strict_types=1);
namespace Concourse\Extension;
use Concourse\Plugins\Context;
use Concourse\Plugins\Plugin;
use Concourse\Support\Input as I;
use Concourse\Support\HttpError as E;

final class Celebrations implements Plugin
{
    public function register(Context $c):void
    {
        $a=$c->app;$c->block('main');
        $c->route('GET','/me',fn():array=>$c->record('member_'.$a->user['id'])??['birthday'=>'','show_birthday'=>false,'show_anniversary'=>false],'member');
        $c->route('PATCH','/me',function(array $b)use($c,$a):array{
            $birthday=I::text($b['birthday']??'','Birthday',5,0);
            E::check($birthday===''||preg_match('/^(\d{2})-(\d{2})$/D',$birthday,$m)&&checkdate((int)$m[1],(int)$m[2],2000),400,'Choose a valid birthday month and day.');
            foreach(['show_birthday','show_anniversary']as$key)E::check(is_bool($b[$key]??null),400,'Sharing choices must be booleans.');
            E::check(!$b['show_birthday']||$birthday!=='',400,'Choose a birthday before sharing it.');
            $row=['birthday'=>$birthday,'show_birthday'=>$b['show_birthday'],'show_anniversary'=>$b['show_anniversary']];$c->putRecord('member_'.$a->user['id'],$row);return $row;
        },'member');
        $c->route('GET','/today',function()use($a):array{
            // Only explicit opt-ins are selected. No birth year is collected or returned.
            $day=gmdate('m-d');$year=(int)gmdate('Y');$leap=!checkdate(2,29,$year)&&$day==='02-28';
            $join=$a->db->driver==='mysql'?"CONCAT('plugin_celebrations_r_member_',u.id)":"'plugin_celebrations_r_member_' || u.id";
            $rows=$a->db->all("SELECT u.*,s.value AS celebration_preferences FROM {users} u JOIN {settings} s ON s.setting_key=".$join." WHERE u.banned=0 AND (u.suspended_until IS NULL OR u.suspended_until<=?) AND ((s.value LIKE ? AND (s.value LIKE ? OR s.value LIKE ?)) OR (s.value LIKE ? AND SUBSTR(u.created_at,6,5)=? AND SUBSTR(u.created_at,1,4)<?)) ORDER BY u.username LIMIT 100",[I::now(),'%"show_birthday":true%','%"birthday":"'.$day.'"%','%"birthday":"'.($leap?'02-29':$day).'"%','%"show_anniversary":true%',$day,(string)$year]);
            $birthdays=[];$anniversaries=[];
            foreach($rows as$row){$prefs=I::json($row['celebration_preferences']);$member=$a->publicMember($row);
                if(($prefs['show_birthday']??false)&&(($prefs['birthday']??'')===$day||$leap&&($prefs['birthday']??'')==='02-29'))$birthdays[]=$member;
                $years=$year-(int)substr($row['created_at'],0,4);if(($prefs['show_anniversary']??false)&&substr($row['created_at'],5,5)===$day&&$years>0)$anniversaries[]=[...$member,'years'=>$years];
            }return ['birthdays'=>$birthdays,'anniversaries'=>$anniversaries,'date'=>gmdate('Y-m-d'),'timezone'=>'UTC'];
        },'member');
    }
}
