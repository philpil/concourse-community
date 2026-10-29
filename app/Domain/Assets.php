<?php
declare(strict_types=1);
namespace Concourse\Domain;

use Concourse\App;
use Concourse\Support\HttpError as E;
use Concourse\Support\Input as I;

final class Assets
{
    public function __construct(private readonly App $app) {}
    public function register():void
    {
        $a=$this->app;$db=$a->db;
        $a->route('GET','/api/me/assets',function(array $b,array $p,array $q)use($a,$db):array {
            $page=I::page($q,24);$search='%'.mb_substr((string)($q['q']??''),0,100).'%';
            return [...$page,'items'=>$db->all('SELECT id,name,mime,size,created_at FROM {assets} WHERE owner_id=? AND name LIKE ? ORDER BY id DESC LIMIT ? OFFSET ?',[$a->user['id'],$search,$page['size'],$page['offset']]),'total'=>(int)$db->scalar('SELECT COUNT(*) FROM {assets} WHERE owner_id=? AND name LIKE ?',[$a->user['id'],$search])];
        },'member');
        $a->route('POST','/api/assets',fn(array $b):array=>$this->upload($b),'member');
        $a->route('GET','/api/assets/(\d+)',function(array $b,array $p)use($a,$db):never {
            $asset=$this->visible((int)$p[0]);$file=ROOT.'/storage/uploads/'.$asset['storage_name'];E::check(is_file($file),404,'File not found.');
            header('Content-Type: '.$asset['mime']);header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store');header("Content-Security-Policy: default-src 'none'; sandbox");
            $inline=str_starts_with($asset['mime'],'image/');$name=preg_replace('/[^a-zA-Z0-9._ -]/','_',$asset['name']);header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.$name.'"; filename*=UTF-8\'\''.rawurlencode($asset['name']));readfile($file);exit;
        });
    }
    public function upload(array $input):array
    {
        $a=$this->app;$a->requireUser(true);$a->limit('upload:'.$a->user['id'],30,3600);
        $name=preg_replace('/[^\p{L}\p{N}._ -]/u','_',I::text($input['name']??null,'Filename',160));
        E::check(is_string($input['base64']??null)&&strlen($input['base64'])<=11200000,400,'Invalid upload.');
        $bytes=base64_decode($input['base64'],true);E::check($bytes!==false&&strlen($bytes)>0&&strlen($bytes)<=8*1024*1024,400,'Files must be 1 byte–8 MB.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(str_ends_with(mb_strtolower($name),'.txt')&&!str_contains($bytes,"\0")&&in_array($mime,['text/plain','application/octet-stream'],true))$mime='text/plain';
        E::check(in_array($mime,['image/png','image/jpeg','image/gif','image/webp','application/pdf','application/zip','text/plain'],true),400,'Supported files: PNG, JPG, GIF, WebP, PDF, ZIP and TXT.');
        $extensions=['image/png'=>['png'],'image/jpeg'=>['jpg','jpeg'],'image/gif'=>['gif'],'image/webp'=>['webp'],'application/pdf'=>['pdf'],'application/zip'=>['zip'],'text/plain'=>['txt']];E::check(in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$extensions[$mime],true),400,'The filename extension must match the validated file type.');
        if(str_starts_with($mime,'image/')){$size=@getimagesizefromstring($bytes);E::check($size!==false&&$size[0]*$size[1]<=40000000,400,'Images must be valid and no larger than 40 megapixels.');}
        $storage=bin2hex(random_bytes(24)).'.bin';$path=ROOT.'/storage/uploads/'.$storage;
        try{$id=$a->db->transaction(function()use($a,$bytes,$path,$name,$mime,$storage):int{
            $a->db->run('UPDATE {users} SET auth_epoch=auth_epoch WHERE id=?',[$a->user['id']]);
            $used=(int)$a->db->scalar('SELECT COALESCE(SUM(size),0) FROM {assets} WHERE owner_id=?',[$a->user['id']]);E::check($used+strlen($bytes)<=100*1024*1024,403,'Your 100 MB upload allowance is full.');
            E::check(file_put_contents($path,$bytes,LOCK_EX)!==false,500,'The file could not be stored.');
            return $a->db->insert('assets',['owner_id'=>$a->user['id'],'name'=>$name,'mime'=>$mime,'storage_name'=>$storage,'sha256'=>hash('sha256',$bytes),'size'=>strlen($bytes)]);
        });}catch(\Throwable $error){if(is_file($path))unlink($path);throw $error;}
        return ['id'=>$id,'name'=>$name,'mime'=>$mime,'size'=>strlen($bytes)];
    }
    public function attach(string $type,int $id,mixed $ids):void
    {
        E::check($ids===null||is_array($ids)&&count($ids)<=5,400,'Attach up to five files.');$table=$type==='post'?'post_assets':'message_assets';$column=$type==='post'?'post_id':'message_id';
        foreach(array_unique($ids??[]) as $asset){$asset=I::id($asset);E::check($this->app->db->one('SELECT id FROM {assets} WHERE id=? AND owner_id=?',[$asset,$this->app->user['id']])!==null,400,'Choose one of your own uploads.');$this->app->db->insert($table,[$column=>$id,'asset_id'=>$asset]);}
    }
    public function visible(int $id):array
    {
        $a=$this->app;$db=$a->db;$asset=$db->one('SELECT * FROM {assets} WHERE id=?',[$id]);E::check($asset!==null,404,'File not found.');
        $allowed=(int)($a->user['id']??0)===(int)$asset['owner_id']||(int)(new \Concourse\Support\Appearance($a))->get()['logo_id']===$id;
        if(!$allowed&&(new \Concourse\Support\Recognition($a))->usesImage($id))$allowed=true;
        if(!$allowed&&$db->one('SELECT id FROM {users} WHERE banned=0 AND (avatar_id=? OR cover_id=?)',[$id,$id]))$allowed=true;
        if(!$allowed)foreach($db->all('SELECT post_id FROM {post_assets} WHERE asset_id=?',[$id])as$row)try{$a->access->post((int)$row['post_id']);$allowed=true;break;}catch(E $ignored){}
        if(!$allowed&&$a->user)if($db->one('SELECT m.id FROM {messages} m JOIN {message_assets} a ON a.message_id=m.id JOIN {thread_members} t ON t.thread_id=m.thread_id WHERE a.asset_id=? AND t.user_id=? AND t.left_at IS NULL',[$id,$a->user['id']]))$allowed=true;
        if(!$allowed){$items=$db->all('SELECT id FROM {content} WHERE asset_id=? UNION SELECT content_id AS id FROM {download_releases} WHERE asset_id=? UNION SELECT content_id AS id FROM {content_assets} WHERE asset_id=?',[$id,$id,$id]);foreach($items as$item)try{$content=$a->access->content((int)$item['id']);if($content['published']&&(!$content['publish_at']||$content['publish_at']<=I::now())){$allowed=true;break;}}catch(E $ignored){}}
        E::check($allowed,404,'File not found.');return $asset;
    }
}
