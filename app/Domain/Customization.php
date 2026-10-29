<?php
declare(strict_types=1);
namespace Concourse\Domain;

use Concourse\App;
use Concourse\Support\Appearance;
use Concourse\Support\Languages;
use Concourse\Support\HttpError as E;
use Concourse\Support\Input as I;

final class Customization
{
    public function __construct(private readonly App $app) {}
    public function register(): void
    {
        $a=$this->app;$db=$a->db;$languages=new Languages($a);$appearance=new Appearance($a);
        $a->route('GET','/api/languages',fn():array=>$languages->listing());
        $a->route('GET','/api/languages/([a-zA-Z0-9-]+)',function(array $b,array $p)use($languages):array {$code=Languages::code($p[0]);E::check(in_array($code,$languages->settings()['enabled'],true),404,'Language is not enabled.');return $languages->pack($code);});
        $a->route('GET','/api/appearance/style',function()use($a,$appearance):never {header('Content-Type: text/css; charset=utf-8');echo Appearance::css($appearance->get(),$a->basePath());exit;});
        $a->route('GET','/api/admin/appearance',fn():array=>['theme'=>$appearance->get(),'defaults'=>Appearance::defaults(),'block_labels'=>\Concourse\Plugins\Manager::blockLabels()],'admin:settings');
        $a->route('PATCH','/api/admin/appearance',function(array $b)use($a,$db,$appearance):array {$safe=$appearance->validate($b);$theme=array_replace_recursive($appearance->get(),$safe);$db->transaction(function()use($a,$theme):void {$a->set('theme_config',$theme);$a->set('accent',$theme['light']['accent']);$a->audit('theme-settings','appearance');});return ['theme'=>$theme];},'admin:settings');
        $a->route('GET','/api/admin/languages',fn():array=>[...$languages->listing(true),'source'=>$languages->all()['en']],'admin:settings');
        $a->route('GET','/api/admin/languages/([a-zA-Z0-9-]+)',function(array $b,array $p)use($languages):array {$code=Languages::code($p[0]);E::check(isset($languages->all()[$code]),404,'Language pack not found.');return $languages->all()[$code];},'admin:settings');
        $a->route('POST','/api/admin/languages/packs',function(array $b)use($a,$languages,$db):array {$pack=$languages->validate($b);$packs=I::json($a->setting('language_packs','{}'));E::check(isset($packs[$pack['code']])||count($packs)<100,400,'Keep at most 100 customised language packs.');E::check(strlen(json_encode($pack,JSON_THROW_ON_ERROR))<=450000,400,'Keep a language pack below 450 KB.');$db->transaction(function()use($a,$languages,$pack):void {$languages->store($pack);$a->audit('language-pack','language',null,$pack['code']);});return ['code'=>$pack['code']];},'admin:settings');
        $a->route('PATCH','/api/admin/languages',function(array $b)use($a,$languages,$db):array {$code=Languages::code($b['default']??null);$enabled=$b['enabled']??null;E::check(is_array($enabled)&&in_array('en',$enabled,true)&&in_array($code,$enabled,true)&&!array_diff($enabled,array_keys($languages->all())),400,'Enable English and the default language, using installed packs.');E::check(is_bool($b['automatic']??null),400,'Automatic language selection must be a boolean.');$db->transaction(function()use($a,$code,$enabled,$b):void {$a->set('language',$code);$a->set('enabled_languages',array_values(array_unique($enabled)));$a->set('language_automatic',$b['automatic']?'true':'false');$a->audit('language-settings','language');});return ['ok'=>true];},'admin:settings');
    }
}
