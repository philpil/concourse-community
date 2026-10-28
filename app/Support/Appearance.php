<?php
declare(strict_types=1);
namespace Concourse\Support;

use Concourse\App;

final class Appearance
{
    public function __construct(private readonly App $app) {}
    public static function defaults(): array
    {
        return ['light'=>['accent'=>'#137f8d','nav'=>'#183d43','text'=>'#283d47','muted'=>'#667780','canvas'=>'#f5f7f8','surface'=>'#ffffff','subtle'=>'#fafbfc','line'=>'#e7ecee','soft'=>'#f0f4f5','tint'=>'#eaf4f1','hero'=>'#edf5f1','hero_line'=>'#dcebe4','danger'=>'#b74646'],
            'dark'=>['accent'=>'#52b8c2','nav'=>'#102c32','text'=>'#dbe6ea','muted'=>'#a0b2ba','canvas'=>'#142126','surface'=>'#1c2c32','subtle'=>'#1a282e','line'=>'#2b3d45','soft'=>'#24373e','tint'=>'#1e3c39','hero'=>'#203b36','hero_line'=>'#2c4a41','danger'=>'#eb9999'],
            'font'=>'system','font_size'=>14,'post_size'=>14,'content_width'=>1680,'sidebar_width'=>215,'radius'=>8,'density'=>'comfortable','sidebar'=>true,'hero'=>true,'avatars'=>true,'default_mode'=>'auto','logo_id'=>null,'brand_mode'=>'logo-title'];
    }
    public function get(): array
    {
        $saved=Input::json($this->app->setting('theme_config','{}'));$defaults=self::defaults();
        if(!$saved)$defaults['light']['accent']=$this->app->setting('accent',$defaults['light']['accent']);
        return array_replace_recursive($defaults,$saved);
    }
    public function validate(array $input): array
    {
        $defaults=self::defaults();HttpError::check(!array_diff(array_keys($input),array_keys($defaults)),400,'Unknown theme option.');$safe=[];
        foreach(['light','dark']as$mode)if(isset($input[$mode])){HttpError::check(is_array($input[$mode])&&!array_diff(array_keys($input[$mode]),array_keys($defaults[$mode])),400,'Unknown theme colour.');foreach($input[$mode]as$key=>$value)$safe[$mode][$key]=Input::color($value);}
        foreach(['font'=>['system','serif','mono','rounded'],'density'=>['comfortable','compact'],'default_mode'=>['auto','light','dark']]as$key=>$choices)if(isset($input[$key]))$safe[$key]=Input::choice($input[$key],$choices);
        foreach(['font_size'=>[12,20],'post_size'=>[12,24],'content_width'=>[960,1920],'sidebar_width'=>[180,320],'radius'=>[0,24]]as$key=>$range)if(isset($input[$key]))$safe[$key]=Input::id($input[$key],$key,...$range);
        foreach(['sidebar','hero','avatars']as$key)if(array_key_exists($key,$input)){HttpError::check(is_bool($input[$key]),400,'Theme switches must be booleans.');$safe[$key]=$input[$key];}
        if(isset($input['brand_mode']))$safe['brand_mode']=Input::choice($input['brand_mode'],['logo-title','logo-only']);
        if(array_key_exists('logo_id',$input)){$id=$input['logo_id']===null?null:Input::id($input['logo_id']);if($id){$asset=$this->app->db->one('SELECT id FROM {assets} WHERE id=? AND (owner_id=? OR id=?) AND mime LIKE ? AND size<=? ',[$id,$this->app->user['id'],$this->get()['logo_id']??0,'image/%',2*1024*1024]);HttpError::check($asset!==null,400,'Choose your own uploaded logo image, up to 2 MB.');}$safe['logo_id']=$id;}
        return $safe;
    }
    public static function css(array $theme): string
    {
        $css='';foreach(['light','dark']as$mode){$css.=($mode==='light'?':root':':root[data-theme="dark"]').'{';foreach($theme[$mode]as$key=>$value)$css.='--'.str_replace('_','-',$key).':'.$value.';';$css.='}';}
        $fonts=['system'=>'system-ui,-apple-system,"Segoe UI",sans-serif','serif'=>'Georgia,"Times New Roman",serif','mono'=>'ui-monospace,Consolas,monospace','rounded'=>'"Arial Rounded MT Bold",system-ui,sans-serif'];
        $css.=':root{--community-font:'.$fonts[$theme['font']].';--community-font-size:'.$theme['font_size'].'px;--post-font-size:'.$theme['post_size'].'px;--content-width:'.$theme['content_width'].'px;--sidebar-width:'.$theme['sidebar_width'].'px;--card-radius:'.$theme['radius'].'px;--row-padding:'.($theme['density']==='compact'?'10px':'18px').';}';
        if(!$theme['sidebar'])$css.='.layout>.sidebar{display:none}.layout{grid-template-columns:minmax(0,1fr)}';
        if(!$theme['hero'])$css.='.main .hero{display:none}';
        if(!$theme['avatars'])$css.='.avatar{visibility:hidden}';
        if(($theme['brand_mode']??'logo-title')==='logo-only'&&!empty($theme['logo_id']))$css.='.brand>span{display:none}.brand>img{width:auto;height:48px;max-width:240px;object-fit:contain}@media(max-width:700px){.brand>img{max-width:150px;height:38px}}';
        return $css;
    }
}
