<?php
declare(strict_types=1);
namespace Concourse\Support;

use Concourse\App;

final class Languages
{
    private ?array $cache=null;
    public function __construct(private readonly App $app) {}
    public static function code(mixed $value): string
    {
        HttpError::check(is_string($value)&&preg_match('/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8}){0,5}$/D',$value)===1,400,'Use a valid language code, for example fr, pt-BR or zh-Hant.');
        return strtolower($value);
    }
    public function all(): array
    {
        if($this->cache!==null)return $this->cache;$packs=[];
        foreach(glob(ROOT.'/languages/*.json')?:[] as $path){$pack=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$packs[$pack['code']]=$pack;}
        foreach(Input::json($this->app->setting('language_packs','{}')) as $code=>$meta){$messages=[];for($i=0;$i<(int)$meta['chunks'];$i++)$messages=array_replace($messages,Input::json($this->app->setting('language_pack.'.$code.'.'.$i,'{}')));$packs[$code]=['code'=>$code,'name'=>$meta['name'],'direction'=>$meta['direction'],'messages'=>$messages];}
        return $this->cache=$packs;
    }
    public function settings(): array
    {
        $all=$this->all();$enabled=Input::json($this->app->setting('enabled_languages','[]'));
        if(!$enabled)$enabled=array_keys($all);
        $enabled=array_values(array_intersect(array_keys($all),$enabled));
        $default=$this->app->setting('language','en');if(!in_array($default,$enabled,true))$default='en';
        return ['default'=>$default,'automatic'=>$this->app->setting('language_automatic','true')==='true','enabled'=>$enabled];
    }
    public function selected(): string
    {
        $s=$this->settings();$cookie=strtolower((string)($_COOKIE['concourse_language']??''));
        if(in_array($cookie,$s['enabled'],true))return $cookie;
        if($s['automatic']){
            $preferences=[];foreach(explode(',',substr($_SERVER['HTTP_ACCEPT_LANGUAGE']??'',0,1000))as$part){$pieces=explode(';',trim($part));$q=1.0;if(isset($pieces[1])&&preg_match('/^q=([0-9.]+)$/',trim($pieces[1]),$m))$q=(float)$m[1];if($q>0&&$q<=1)$preferences[]=['code'=>strtolower($pieces[0]),'q'=>$q];}
            usort($preferences,static fn(array $a,array $b):int=>$b['q']<=>$a['q']);
            foreach($preferences as$p){$code=$p['code'];if(in_array($code,$s['enabled'],true))return $code;$base=explode('-',$code)[0];if(in_array($base,$s['enabled'],true))return $base;}
        }
        return $s['default'];
    }
    public function pack(?string $code=null): array
    {
        $all=$this->all();return $all[$code??$this->selected()]??$all['en'];
    }
    public function text(string $message): string { return $this->pack()['messages'][$message]??$message; }
    public function listing(bool $admin=false): array
    {
        $s=$this->settings();$base=$this->all()['en']['messages'];$items=[];
        foreach($this->all()as$pack){if(!$admin&&!in_array($pack['code'],$s['enabled'],true))continue;$translated=count(array_intersect_key($pack['messages'],$base));$items[]=['code'=>$pack['code'],'name'=>$pack['name'],'direction'=>$pack['direction'],'enabled'=>in_array($pack['code'],$s['enabled'],true),'translated'=>$translated,'total'=>count($base),'coverage'=>(int)round($translated/max(1,count($base))*100)];}
        return [...$s,'selected'=>$this->selected(),'items'=>$items];
    }
    public function store(array $pack): void
    {
        $chunks=[];$chunk=[];foreach($pack['messages']as$key=>$value){$candidate=[...$chunk,$key=>$value];if(strlen(json_encode($candidate,JSON_THROW_ON_ERROR))>60000&&$chunk){$chunks[]=$chunk;$chunk=[];}$chunk[$key]=$value;}if($chunk||!$chunks)$chunks[]=$chunk;
        $index=Input::json($this->app->setting('language_packs','{}'));$old=(int)($index[$pack['code']]['chunks']??0);$bytes=strlen(json_encode($pack,JSON_THROW_ON_ERROR));$total=$bytes;foreach($index as$code=>$meta)if($code!==$pack['code'])$total+=(int)($meta['bytes']??0);HttpError::check($total<=5*1024*1024,400,'Custom language packs exceed the 5 MB allowance.');$index[$pack['code']]=['name'=>$pack['name'],'direction'=>$pack['direction'],'chunks'=>count($chunks),'bytes'=>$bytes];HttpError::check(strlen(json_encode($index,JSON_THROW_ON_ERROR))<=60000,400,'Language pack index is full.');
        foreach($chunks as$i=>$messages)$this->app->set('language_pack.'.$pack['code'].'.'.$i,$messages);
        for($i=count($chunks);$i<$old;$i++)$this->app->db->run('DELETE FROM {settings} WHERE setting_key=?',['language_pack.'.$pack['code'].'.'.$i]);
        $this->app->set('language_packs',$index);$this->cache=null;
    }
    public function validate(mixed $pack): array
    {
        HttpError::check(is_array($pack),400,'Upload a language pack object.');$code=self::code($pack['code']??null);
        HttpError::check($code!=='en',400,'Keep the English source pack intact; use a regional code for a customised English pack.');
        $messages=$pack['messages']??null;HttpError::check(is_array($messages)&&count($messages)<=10000,400,'A language pack supports up to 10,000 phrases.');$safe=[];
        foreach($messages as$key=>$value){HttpError::check(is_string($key)&&strlen($key)>0&&strlen($key)<=3000&&is_string($value)&&strlen($value)<=6000,400,'Language phrases and translations must be bounded strings.');
            HttpError::check(!preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f]/u',$value),400,'Translations must be plain text without HTML.');
            preg_match_all('/\{\d+\}/',$key,$a);preg_match_all('/\{\d+\}/',$value,$b);$a=array_unique($a[0]);$b=array_unique($b[0]);sort($a);sort($b);HttpError::check($a===$b,400,'Keep every numbered placeholder in its translation.');
            $safe[$key]=$value;
        }
        return ['code'=>$code,'name'=>Input::text($pack['name']??null,'Language name',100),'direction'=>Input::choice($pack['direction']??'ltr',['ltr','rtl']),'messages'=>$safe];
    }
}
