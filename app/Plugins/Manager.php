<?php
declare(strict_types=1);
namespace Concourse\Plugins;
use Concourse\App;
use Concourse\Support\Input;
use Concourse\Support\HttpError;

final class Manager
{
    public const API_VERSION=1;
    private array $blocks=[];
    private array $errors=[];
    public function __construct(private readonly App $app){}
    /** Discover source-controlled manifests; filenames never come from a web request. */
    public static function catalog():array
    {
        $out=[];foreach(glob(ROOT.'/plugins/*/manifest.json')?:[]as$file){$id=basename(dirname($file));if(!preg_match('/^[a-z][a-z0-9-]{0,31}$/D',$id)||filesize($file)>32768)continue;
            $manifest=json_decode((string)file_get_contents($file),true);if(!is_array($manifest)||($manifest['id']??null)!==$id||($manifest['api_version']??null)!==self::API_VERSION)continue;
            if(!is_string($manifest['class']??null)||!preg_match('/^Concourse\\\\Extension\\\\[a-zA-Z][a-zA-Z0-9_]*$/D',$manifest['class']))continue;
            try{
                foreach(['name'=>80,'version'=>40,'description'=>1000]as$key=>$max)Input::text($manifest[$key]??null,$key,$max,0);
                $blocks=$manifest['blocks']??[];$fields=$manifest['settings']??[];
                if(!is_array($blocks)||!array_is_list($blocks)||count($blocks)>10||!is_array($fields)||!array_is_list($fields)||count($fields)>20)continue;
                $seen=[];foreach($blocks as$block){if(!is_array($block)||!is_string($block['key']??null)||!preg_match('/^[a-z][a-z0-9_]{0,20}$/D',$block['key'])||isset($seen[$block['key']]))throw new \LogicException('Invalid plugin block.');$seen[$block['key']]=true;Input::text($block['label']??null,'Block label',80);}
                $seen=[];foreach($fields as$field){$key=$field['key']??'';if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_]{0,31}$/D',$key)||isset($seen[$key]))throw new \LogicException('Invalid plugin setting.');$seen[$key]=true;Input::text($field['label']??null,'Setting label',80);$type=Input::choice($field['type']??null,['text','integer','boolean']);if(isset($field['public'])&&!is_bool($field['public']))throw new \LogicException('Invalid public flag.');if($type==='text')Input::text($field['default']??null,'Default',Input::id($field['max']??500,'Maximum',1,1000),0);elseif($type==='integer')Input::id($field['default']??null,'Default',Input::id($field['min']??0,'Minimum',0,1000000),Input::id($field['max']??1000000,'Maximum',0,1000000));elseif(!is_bool($field['default']??null))throw new \LogicException('Invalid boolean default.');}
            }catch(\Throwable $ignored){continue;}
            $out[$id]=$manifest;
        }return $out;
    }
    public static function blockDefaults():array
    {
        $out=[];foreach(self::catalog()as$id=>$manifest)foreach($manifest['blocks']??[]as$block)if(preg_match('/^[a-z][a-z0-9_]{0,20}$/D',$block['key']??''))$out[]=['id'=>'plugin_'.$id.'_'.$block['key'],'region'=>'main','visible'=>false];return $out;
    }
    public static function blockLabels():array
    {
        $out=[];foreach(self::catalog()as$id=>$manifest)foreach($manifest['blocks']??[]as$block)$out['plugin_'.$id.'_'.$block['key']]=$block['label'];return $out;
    }
    public function state(string $id):array
    {
        $manifest=self::catalog()[$id]??null;HttpError::check($manifest!==null,404,'Plugin not found.');$saved=Input::json($this->app->setting('plugin_'.$id.'_state','{}'));$settings=[];
        foreach($manifest['settings']??[]as$field)$settings[$field['key']]=$saved['settings'][$field['key']]??$field['default'];
        return ['enabled'=>($saved['enabled']??false)===true,'settings'=>$settings];
    }
    public function boot():void
    {
        foreach(self::catalog()as$id=>$manifest)if($this->state($id)['enabled'])try{
            require_once ROOT.'/plugins/'.$id.'/plugin.php';$class=$manifest['class'];$plugin=new $class();if(!$plugin instanceof Plugin)throw new \RuntimeException('Plugin must implement the versioned interface.');$plugin->register(new Context($this->app,$id,$this));
        }catch(\Throwable $error){$this->errors[$id]='Plugin could not be loaded. Check the server log.';error_log((string)$error);}
    }
    public function registerBlock(string $id,string $key):void
    {
        $manifest=self::catalog()[$id];HttpError::check(in_array($key,array_column($manifest['blocks']??[],'key'),true),400,'Declare the plugin block in its manifest.');$this->blocks[$id][]=$key;
    }
    public function listing():array
    {
        $out=[];foreach(self::catalog()as$id=>$manifest)$out[]=[...$manifest,'settings_schema'=>$manifest['settings']??[],...$this->state($id),'error'=>$this->errors[$id]??null];return $out;
    }
    public function save(string $id,array $input):void
    {
        $manifest=self::catalog()[$id]??null;HttpError::check($manifest!==null,404,'Plugin not found.');HttpError::check(is_bool($input['enabled']??null)&&is_array($input['settings']??null),400,'Provide an enabled switch and plugin settings.');$settings=[];$fields=$manifest['settings']??[];HttpError::check(!array_diff(array_keys($input['settings']),array_column($fields,'key')),400,'Unknown plugin setting.');
        foreach($fields as$field){$value=array_key_exists($field['key'],$input['settings'])?$input['settings'][$field['key']]:$field['default'];$settings[$field['key']]=match($field['type']){'text'=>Input::text($value,$field['label'],$field['max']??500,0),'integer'=>Input::id($value,$field['label'],$field['min']??0,$field['max']??1000000),'boolean'=>is_bool($value)?$value:throw new HttpError(400,'Plugin switches must be booleans.'),default=>throw new \LogicException('Unsupported plugin setting type.')};}
        HttpError::check(strlen(json_encode($settings,JSON_THROW_ON_ERROR))<=45000,400,'Keep plugin settings below 45 KB.');
        $this->app->db->transaction(function()use($id,$input,$settings):void{$this->app->set('plugin_'.$id.'_state',['enabled'=>$input['enabled'],'settings'=>$settings]);$this->app->audit('plugin-settings','plugin',null,$id.':'.($input['enabled']?'enabled':'disabled'));});
    }
    public function client():array
    {
        $out=[];foreach(self::catalog()as$id=>$manifest)if($this->state($id)['enabled']&&!isset($this->errors[$id])&&($manifest['frontend']??false)){
            $state=$this->state($id);$public=[];foreach($manifest['settings']??[]as$field)if(($field['public']??false)===true)$public[$field['key']]=$state['settings'][$field['key']];
            $out[]=['id'=>$id,'settings'=>$public,'blocks'=>array_values(array_filter($manifest['blocks']??[],fn(array $b):bool=>in_array($b['key'],$this->blocks[$id]??[],true)))];
        }return $out;
    }
}
