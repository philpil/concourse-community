<?php
declare(strict_types=1);
namespace Concourse\Support;
use Concourse\App;
use Concourse\Access;

final class Recognition
{
    public const ICONS=['star','trophy','spark','heart','check','shield','book','chat'];
    private array $cache=[];
    private ?array $catalog=null;
    private ?array $publicForums=null;
    public function __construct(private readonly App $app){}
    public function stats(int $id):array
    {
        $db=$this->app->db;$ids=$this->publicForums??=(new Access($db,null))->ids();if(!$ids)return ['posts'=>0,'reputation'=>0];
        $where='p.author_id=? AND p.hidden=0 AND p.approved=1 AND p.deleted_at IS NULL AND t.hidden=0 AND t.approved=1 AND t.deleted_at IS NULL AND (t.publish_at IS NULL OR t.publish_at<=?) AND t.forum_id IN ('.$db->listMarks($ids).')';
        $args=[$id,Input::now(),...$ids];
        return ['posts'=>(int)$db->scalar('SELECT COUNT(*) FROM {posts} p JOIN {topics} t ON t.id=p.topic_id WHERE '.$where,$args),'reputation'=>(int)$db->scalar('SELECT COUNT(*) FROM {reactions} r JOIN {posts} p ON p.id=r.post_id JOIN {topics} t ON t.id=p.topic_id WHERE '.$where,$args)];
    }
    private function catalog():array
    {
        if($this->catalog===null){$this->catalog=['badges'=>$this->app->db->all('SELECT * FROM {badges}'),'ranks'=>$this->app->db->all('SELECT * FROM {ranks} ORDER BY points,id'),'rules'=>[]];foreach($this->app->db->all("SELECT setting_key,value FROM {settings} WHERE setting_key LIKE 'reward_%'")as$r)$this->catalog['rules'][$r['setting_key']]=Input::json($r['value']);}return $this->catalog;
    }
    public function rule(string $kind,int $id):array{return $this->catalog()['rules']['reward_'.$kind.'_'.$id]??[];}
    /** Only images referenced by a current badge definition are public artwork. */
    public function usesImage(int $assetId):bool
    {
        foreach($this->catalog()['badges']as$badge)if((int)($this->rule('badge',(int)$badge['id'])['icon_asset_id']??0)===$assetId)return true;
        return false;
    }
    public function award(int $id,?array $stats=null):void
    {
        $stats??=$this->stats($id);$db=$this->app->db;
        $earned=array_flip(array_map('intval',array_column($db->all('SELECT badge_id FROM {user_badges} WHERE user_id=?',[$id]),'badge_id')));
        foreach($this->catalog()['badges']as$b)if(!isset($earned[(int)$b['id']])&&$stats['posts']>=(int)$b['threshold_posts']&&$stats['reputation']>=(int)$b['threshold_reputation'])$db->upsert('user_badges',['user_id'=>$id,'badge_id'=>$b['id']],['user_id','badge_id']);
    }
    public function display(int $id):array
    {
        if(isset($this->cache[$id]))return $this->cache[$id];$db=$this->app->db;$stats=$this->stats($id);$this->award($id,$stats);$rank='Member';$best=-1;
        foreach($this->catalog()['ranks']as$r){$rule=$this->rule('rank',(int)$r['id']);$metric=$rule['metric']??'reputation';if($stats[$metric]>=(int)$r['points']&&(int)$r['points']>=$best){$rank=$r['name'];$best=(int)$r['points'];}}
        $badges=$db->all('SELECT b.* FROM {badges} b JOIN {user_badges} ub ON ub.badge_id=b.id WHERE ub.user_id=? ORDER BY b.threshold_posts DESC,b.threshold_reputation DESC,b.id DESC',[$id]);$title='';
        foreach($badges as&$badge){$rule=$this->rule('badge',(int)$badge['id']);$badge['icon']=$rule['icon']??'star';$badge['icon_asset_id']=$rule['icon_asset_id']??null;$badge['title']=$rule['title']??'';$score=max((int)$badge['threshold_posts'],(int)$badge['threshold_reputation']);if($badge['title']!==''&&($score>$best||($score===$best&&$title===''))){$title=$badge['title'];$best=$score;}}
        return $this->cache[$id]=['rank'=>$title?:$rank,'badges'=>$badges,'qualifying_posts'=>$stats['posts']];
    }
}
