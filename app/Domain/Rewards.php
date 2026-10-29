<?php
declare(strict_types=1);
namespace Concourse\Domain;
use Concourse\App;
use Concourse\Support\Input as I;
use Concourse\Support\HttpError as E;
use Concourse\Support\Recognition;

final class Rewards
{
    public function __construct(private readonly App $app){}
    public function register():void
    {
        $a=$this->app;$db=$a->db;
        $a->route('GET','/api/admin/rewards',function()use($a,$db):array{
            $result=['icons'=>Recognition::ICONS];$service=new Recognition($a);
            foreach(['rank'=>'ranks','badge'=>'badges']as$kind=>$table){$result[$table]=$db->all("SELECT * FROM {{$table}} ORDER BY id");foreach($result[$table]as&$row)$row=[...$row,...$service->rule($kind,(int)$row['id'])];unset($row);}return $result;
        },'admin:members');
        $a->route('POST','/api/admin/rewards',fn(array $b):array=>$this->save($b),'admin:members');
        $a->route('PATCH','/api/admin/rewards/(rank|badge)/(\d+)',fn(array $b,array $p):array=>$this->save([...$b,'kind'=>$p[0]],(int)$p[1]),'admin:members');
        $a->route('DELETE','/api/admin/rewards/(rank|badge)/(\d+)',function(array $b,array $p)use($a,$db):array{
            $table=$p[0]==='rank'?'ranks':'badges';$id=(int)$p[1];E::check($db->one("SELECT id FROM {{$table}} WHERE id=?",[$id])!==null,404,'Reward not found.');
            $db->transaction(function()use($a,$db,$table,$id,$p):void{if($p[0]==='badge')$db->run('DELETE FROM {user_badges} WHERE badge_id=?',[$id]);$db->run("DELETE FROM {{$table}} WHERE id=?",[$id]);$db->run('DELETE FROM {settings} WHERE setting_key=?',['reward_'.$p[0].'_'.$id]);$a->audit('delete-reward',$table,$id);});return ['ok'=>true];
        },'admin:members');
    }
    private function save(array $b,?int $id=null):array
    {
        $a=$this->app;$db=$a->db;$kind=I::choice($b['kind']??null,['rank','badge']);$table=$kind==='rank'?'ranks':'badges';
        $data=['name'=>I::text($b['name']??null,'Name',100)];
        if($kind==='rank'){$data['points']=I::id($b['points']??0,'Threshold',0,1000000);$rule=['metric'=>I::choice($b['metric']??'posts',['posts','reputation'])];}
        else{$data+=['description'=>I::text($b['description']??'','Description',1000,0),'threshold_posts'=>I::id($b['threshold_posts']??1,'Posts',0,1000000),'threshold_reputation'=>I::id($b['threshold_reputation']??0,'Reputation',0,1000000)];$rule=['icon'=>I::choice($b['icon']??'star',Recognition::ICONS),'title'=>I::text($b['title']??'','Awarded title',100,0),'icon_asset_id'=>$this->badgeImage($b,$id)];}
        return $db->transaction(function()use($a,$db,$kind,$table,$data,$rule,$id):array{
            if($id){E::check($db->one("SELECT id FROM {{$table}} WHERE id=?",[$id])!==null,404,'Reward not found.');$db->update($table,$data,'id=?',[$id]);}
            else{E::check((int)$db->scalar("SELECT COUNT(*) FROM {{$table}}")<100,400,'Configure at most 100 rewards of each type.');$id=$db->insert($table,$data);}
            $a->set('reward_'.$kind.'_'.$id,$rule);$a->audit('save-reward',$table,$id);return ['id'=>$id];
        });
    }

    /** A badge may publish the editor's upload or retain its existing artwork. */
    private function badgeImage(array $input,?int $badgeId):?int
    {
        $current=$badgeId?(new Recognition($this->app))->rule('badge',$badgeId)['icon_asset_id']??null:null;
        $value=array_key_exists('icon_asset_id',$input)?$input['icon_asset_id']:$current;
        if($value===null)return null;
        $id=I::id($value,'Badge image');
        $asset=$this->app->db->one('SELECT id FROM {assets} WHERE id=? AND (owner_id=? OR id=?) AND mime IN (?,?,?,?) AND size<=?',[
            $id,$this->app->user['id'],$current??0,'image/png','image/jpeg','image/gif','image/webp',2*1024*1024,
        ]);
        E::check($asset!==null,400,'Choose your own PNG, JPEG, GIF or WebP badge image, up to 2 MB.');
        return $id;
    }
}
