<?php
declare(strict_types=1);
namespace Concourse\Plugins;
use Concourse\App;
use Concourse\Support\Input;
use Concourse\Support\HttpError;

/** Version-one plugin API. PHP extensions share the host application's trust boundary. */
final class Context
{
    public function __construct(public readonly App $app,public readonly string $id,private readonly Manager $manager){}
    public function settings():array{return $this->manager->state($this->id)['settings'];}
    public function user():?array{return $this->app->user?$this->app->publicMember($this->app->user):null;}
    public function site():array{return ['name'=>$this->app->setting('name','Concourse'),'tagline'=>$this->app->setting('tagline'),'base_path'=>$this->app->basePath()];}
    public function route(string $method,string $path,callable $handler,string $permission=''):void
    {
        HttpError::check(str_starts_with($path,'/')&&!str_contains($path,'~'),400,'Plugin routes must use a relative API path.');
        $this->app->route($method,'/api/plugins/'.$this->id.$path,$handler,$permission);
    }
    public function block(string $key):void{$this->manager->registerBlock($this->id,$key);}
    private function prefix():string{return 'plugin_'.$this->id.'_r_';}
    private function key(string $key):string
    {
        HttpError::check(strlen($key)<=100-strlen($this->prefix())&&preg_match('/^[a-zA-Z0-9_-]+$/D',$key)===1,400,'Invalid plugin record key.');return $this->prefix().$key;
    }
    public function record(string $key):?array
    {
        $row=$this->app->db->one('SELECT value FROM {settings} WHERE setting_key=?',[$this->key($key)]);return $row?Input::json($row['value']):null;
    }
    public function putRecord(string $key,array $value):void
    {
        HttpError::check(strlen(json_encode($value,JSON_THROW_ON_ERROR))<=45000,400,'Keep each plugin record below 45 KB.');$this->app->set($this->key($key),$value);
    }
    /** Records sort by their key, newest/highest first. A plugin chooses its own key scheme. */
    public function records(int $limit=100):array
    {
        $limit=Input::id($limit,'Record limit',1,500);$pattern=str_replace(['=','%','_'],['==','=%','=_'],$this->prefix()).'%';$out=[];
        foreach($this->app->db->all("SELECT setting_key,value FROM {settings} WHERE setting_key LIKE ? ESCAPE '=' ORDER BY setting_key DESC LIMIT ?",[$pattern,$limit])as$row)$out[substr($row['setting_key'],strlen($this->prefix()))]=Input::json($row['value']);return $out;
    }
    public function prune(int $keep=100):void
    {
        $keep=Input::id($keep,'Retention limit',1,500);$pattern=str_replace(['=','%','_'],['==','=%','=_'],$this->prefix()).'%';
        // A shared settings-row lock serializes retention and writes on both supported databases.
        $this->app->db->run('UPDATE {settings} SET value=value WHERE setting_key=?',['plugin_'.$this->id.'_state']);
        foreach($this->app->db->all("SELECT setting_key FROM {settings} WHERE setting_key LIKE ? ESCAPE '=' ORDER BY setting_key DESC",[$pattern])as$i=>$row)if($i>=$keep)$this->app->db->run('DELETE FROM {settings} WHERE setting_key=?',[$row['setting_key']]);
    }
}
