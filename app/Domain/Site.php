<?php
declare(strict_types=1);
namespace Concourse\Domain;
use Concourse\App;
use Concourse\Support\Input as I;
use Concourse\Support\HttpError as E;
use Concourse\Support\Navigation;

/** Admin entry points reuse the publishing model and its block/group validation. */
final class Site
{
    public function __construct(private readonly App $app){}
    public function register():void
    {
        $a=$this->app;$db=$a->db;$navigation=new Navigation($a);
        $a->route('GET','/api/navigation',fn():array=>['menus'=>$navigation->visible()]);
        $a->route('GET','/api/admin/navigation',function()use($a,$db,$navigation):array{
            $pages=[];foreach($db->all("SELECT id FROM {content} WHERE kind='page' ORDER BY title")as$row)try{$page=$a->access->content((int)$row['id']);$pages[]=['id'=>$page['id'],'title'=>$page['title'],'published'=>(bool)$page['published']];}catch(E $ignored){}
            return ['menus'=>$navigation->get(),'defaults'=>Navigation::defaults(),'routes'=>Navigation::ROUTES,'icons'=>Navigation::ICONS,'pages'=>$pages];
        },'admin:settings');
        $a->route('PATCH','/api/admin/navigation',function(array $b)use($a,$db,$navigation):array{$safe=$navigation->validate($b['menus']??null);$db->transaction(function()use($a,$safe):void{$a->set('navigation_config',$safe);$a->audit('navigation-settings','community');});return ['ok'=>true];},'admin:settings');
        $a->route('GET','/api/admin/pages',function(array $b,array $p,array $q)use($db):array{$page=I::page($q,30);$search='%'.I::text($q['q']??'','Search',100,0).'%';return [...$page,'items'=>$db->all("SELECT id,title,published,publish_at,created_at,updated_at FROM {content} WHERE kind='page' AND title LIKE ? ORDER BY updated_at DESC,id DESC LIMIT ? OFFSET ?",[$search,$page['size'],$page['offset']]),'total'=>(int)$db->scalar("SELECT COUNT(*) FROM {content} WHERE kind='page' AND title LIKE ?",[$search])];},'admin:content');
        $a->route('GET','/api/admin/pages/(\d+)',fn(array $b,array $p):array=>$this->page((int)$p[0]),'admin:content');
        $a->route('POST','/api/admin/pages',fn(array $b):array=>$this->save($b),'admin:content');
        $a->route('PATCH','/api/admin/pages/(\d+)',fn(array $b,array $p):array=>$this->save($b,(int)$p[0]),'admin:content');
    }
    private function page(int $id):array
    {
        $row=$this->app->db->one("SELECT * FROM {content} WHERE id=? AND kind='page'",[$id]);E::check($row!==null,404,'Custom page not found.');return [...$row,'metadata'=>I::json($row['metadata'])];
    }
    private function save(array $body,?int $id=null):array
    {
        $a=$this->app;$db=$a->db;$existing=$id?$this->page($id):null;$published=array_key_exists('published',$body)?$body['published']:($existing?(bool)$existing['published']:false);E::check(is_bool($published),400,'Published must be a boolean.');
        $data=(new Publishing($a))->pageData($body,$existing);
        return $db->transaction(function()use($a,$db,$id,$existing,$data,$published):array{
            if($id){$db->insert('content_revisions',['content_id'=>$id,'editor_id'=>$a->user['id'],'title'=>$existing['title'],'body'=>$existing['body'],'metadata'=>json_encode($existing['metadata'])]);$db->update('content',[...$data,'published'=>(int)$published,'updated_at'=>I::now()],'id=?',[$id]);}
            else $id=$db->insert('content',['kind'=>'page','author_id'=>$a->user['id'],...$data,'published'=>(int)$published]);
            $a->audit($existing?'edit-page':'create-page','content',$id);return ['id'=>$id];
        });
    }
}
