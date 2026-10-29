<?php
declare(strict_types=1);
namespace Concourse\Support;
use Concourse\App;

final class Navigation
{
    public const ICONS=['chat','grid','clock','people','calendar','file','spark','book','image','edit','trophy','bookmark','eye','help','location'];
    public const ROUTES=['/','/activity','/activity?filter=unread','/activity?filter=following','/activity?filter=bookmarks','/clubs','/events','/members','/library/article','/library/blog','/library/gallery','/library/download','/library/page','/library/course','/leaderboard','/drafts','/streams','/databases'];
    public function __construct(private readonly App $app){}
    public static function defaults():array
    {
        $primary=[['/','Forums','chat'],['/activity','Activity','clock'],['/clubs','Clubs','people'],['/events','Events','calendar'],['/library/download','Resources','file'],['/library/article','Discover','spark'],['/members','Member directory','people']];
        $sidebar=[['/','Forum home','grid'],['/activity','All discussions','chat'],['/activity?filter=unread','Unread content','clock'],['/activity?filter=following','Following','eye'],['/activity?filter=bookmarks','Saved topics','bookmark'],['/clubs','Clubs & groups','people'],['/events','Events calendar','calendar'],['/library/article','Articles','file'],['/library/blog','Member blogs','edit'],['/library/gallery','Gallery','image'],['/library/course','Courses','book'],['/library/page','Community pages','grid'],['/leaderboard','Leaderboard','trophy'],['/drafts','Saved drafts','file','members'],['/streams','Custom streams','clock','members'],['/databases','Community databases','book','members']];
        $out=[];foreach(['primary'=>$primary,'sidebar'=>$sidebar]as$key=>$rows)$out[$key]=array_map(static fn(array $r):array=>['id'=>$key.'-'.substr(hash('sha256',$r[0]),0,12),'label'=>$r[1],'type'=>'route','target'=>$r[0],'icon'=>$r[2],'audience'=>$r[3]??'everyone','enabled'=>true],$rows);return $out;
    }
    public function get():array{return Input::json($this->app->setting('navigation_config','{}'))?:self::defaults();}
    public function validate(mixed $menus):array
    {
        HttpError::check(is_array($menus)&&count($menus)===2&&isset($menus['primary'],$menus['sidebar']),400,'Provide primary and sidebar menus.');$safe=[];
        foreach(['primary','sidebar']as$location){$rows=$menus[$location];HttpError::check(is_array($rows)&&array_is_list($rows)&&count($rows)<=30,400,'Use at most 30 links per menu.');$safe[$location]=[];$seen=[];
            foreach($rows as$row){HttpError::check(is_array($row)&&!array_diff(array_keys($row),['id','label','type','target','icon','audience','enabled']),400,'Invalid menu link.');$id=Input::text($row['id']??null,'Link ID',40);HttpError::check(preg_match('/^[a-zA-Z0-9_-]+$/D',$id)===1&&!isset($seen[$id]),400,'Use unique menu link IDs.');$seen[$id]=true;
                $type=Input::choice($row['type']??null,['route','page','external']);$target=match($type){'route'=>Input::choice($row['target']??null,self::ROUTES),'external'=>Input::safeUrl($row['target']??null),default=>Input::id($row['target']??null)};
                if($type==='page')HttpError::check($this->app->db->one("SELECT id FROM {content} WHERE id=? AND kind='page'",[$target])!==null,400,'Choose an existing custom page.');
                HttpError::check(is_bool($row['enabled']??null),400,'Menu visibility must be a boolean.');
                $safe[$location][]=['id'=>$id,'label'=>Input::text($row['label']??null,'Menu label',60),'type'=>$type,'target'=>$target,'icon'=>Input::choice($row['icon']??'file',self::ICONS),'audience'=>Input::choice($row['audience']??'everyone',['everyone','guests','members','staff']),'enabled'=>$row['enabled']];
            }
        }
        HttpError::check(strlen(json_encode($safe,JSON_THROW_ON_ERROR))<=45000,400,'Keep the menu configuration below 45 KB.');return $safe;
    }
    /** Resolve links for this visitor; private/draft page titles never reach a guest's menu. */
    public function visible():array
    {
        $out=['primary'=>[],'sidebar'=>[]];$user=$this->app->user;
        foreach($out as$key=>$_)foreach($this->get()[$key]as$link){
            if(!$link['enabled']||$link['audience']==='guests'&&$user||$link['audience']==='members'&&!$user||$link['audience']==='staff'&&!in_array($user['role']??'',['admin','moderator'],true))continue;
            if($link['type']==='page'){try{$page=$this->app->access->content((int)$link['target']);if($page['kind']!=='page'||!$page['published']||$page['publish_at']&&$page['publish_at']>Input::now())continue;}catch(HttpError $ignored){continue;}$href='/content/'.$link['target'];}
            else $href=$link['target'];
            $out[$key][]=['id'=>$link['id'],'label'=>$link['label'],'icon'=>$link['icon'],'href'=>$href,'external'=>$link['type']==='external'];
        }
        return $out;
    }
}
