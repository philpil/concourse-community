<?php
declare(strict_types=1);
namespace Concourse\Http;

use Concourse\Access;
use Concourse\App;
use Concourse\Domain\Forums;
use Concourse\Support\Input as I;
use Concourse\Support\Markdown as M;
use Concourse\Support\HttpError;

final class Pages
{
    public function __construct(private readonly App $app){}
    public function render(string $path):void
    {
        $a=$this->app;$base=$a->basePath();
        if($path==='/robots.txt'){header('Content-Type: text/plain; charset=utf-8');echo "User-agent: *\nDisallow: $base/api/\nDisallow: $base/admin/\nDisallow: $base/install/\n".($a->db?'Sitemap: '.$a->config['base_url']."/sitemap.xml\n":'');return;}
        if($path==='/sitemap.xml'){$this->sitemap();return;}
        $title=$a->setting('name','Concourse');$description=$a->setting('tagline','A place for good conversations.');$content='<div class="loading" role="status">Opening your community…</div>';$route=$path;$canonical=($a->config['base_url']??'').$path;$noindex=false;
        if($a->db&&preg_match('~^/topic/(\d+)(?:/[^/]*)?$~D',$path,$m)){
            try{$t=(new Forums($a))->topic((int)$m[1],$_GET);$title=$t['title'].' · '.$title;$description=mb_substr(preg_replace('/\s+/',' ',$t['posts'][0]['body']??''),0,180);$route='/topic/'.$t['id'];$canonical=$a->config['base_url'].$route;$content='<main class="main"><h1>'.M::escape($t['title']).'</h1>';foreach($t['posts']as$p)$content.='<article class="card card-body"><strong>'.M::escape($p['username']).'</strong><div class="prose">'.M::render($p['body']).'</div></article>';$content.='</main>';try{(new Access($a->db,null))->topic((int)$t['id']);}catch(HttpError $ignored){$noindex=true;}}catch(HttpError $error){http_response_code($error->status);$noindex=true;}
        }elseif($a->db&&$path==='/'){$board=$a->dispatch('GET','/api/forums');$content='<main class="main"><h1>'.M::escape($title).'</h1>';foreach($board['categories']as$c){$content.='<h2>'.M::escape($c['title']).'</h2>';foreach($c['forums']as$f)$content.='<article class="card card-body"><h3><a href="'.$base.'/forum/'.$f['id'].'">'.M::escape($f['title']).'</a></h3><p>'.M::escape($f['description']).'</p></article>';}$content.='</main>';}
        elseif($a->db&&preg_match('~^/forum/(\d+)$~D',$path,$m)){$id=(int)$m[1];if(!$a->access->can($id)){http_response_code(404);$noindex=true;}else{$f=$a->db->one('SELECT * FROM {forums} WHERE id=?',[$id]);$title=$f['title'].' · '.$title;$content='<main class="main"><h1>'.M::escape($f['title']).'</h1>';foreach((new Forums($a))->listing(['forum'=>$id])['items']as$t)$content.='<p><a href="'.$base.'/topic/'.$t['id'].'">'.M::escape($t['title']).'</a></p>';$content.='</main>';}}
        if(!$a->db)$noindex=true;$route.=$_GET?'?'.http_build_query($_GET):'';$languages=new \Concourse\Support\Languages($a);$language=$languages->selected();$direction=$languages->pack($language)['direction'];$assetBase=M::escape($base);header('Content-Type: text/html; charset=utf-8');
        // Text/attributes use M::escape; content is renderer-owned markup. Regression: tests/render_security.py and SSR tests.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo '<!doctype html><html lang="'.M::escape($language).'" dir="'.$direction.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="'.M::escape($description).'"><meta name="base-path" content="'.M::escape($base).'"><meta name="initial-route" content="'.M::escape($route).'"><meta property="og:title" content="'.M::escape($title).'"><meta property="og:description" content="'.M::escape($description).'"><meta property="og:type" content="website">'.($noindex?'<meta name="robots" content="noindex,nofollow">':'').'<link rel="canonical" href="'.M::escape($canonical).'"><title>'.M::escape($title).'</title><link rel="icon" type="image/svg+xml" href="'.$assetBase.'/favicon.svg"><link rel="stylesheet" href="'.$assetBase.'/styles.css">'.($a->db?'<link id="community-theme" rel="stylesheet" href="'.$assetBase.'/api/appearance/style">':'').'<script type="module" src="'.$assetBase.'/app.js"></script></head><body><a class="skip" href="#main">'.M::escape($languages->text('Skip to content')).'</a><div id="app">'.$content.'</div><dialog id="modal" aria-labelledby="modal-title"></dialog><div id="toast" role="status" aria-live="polite"></div></body></html>';
    }
    private function sitemap():void
    {
        $a=$this->app;HttpError::check($a->db!==null,404,'Not installed.');$guest=new Access($a->db,null);$ids=$guest->ids();header('Content-Type: application/xml; charset=utf-8');echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';$emit=static function(string $url):void{echo '<url><loc>'.htmlspecialchars($url,ENT_XML1|ENT_QUOTES,'UTF-8').'</loc></url>';};$emit($a->config['base_url'].'/');foreach($ids as$id)$emit($a->config['base_url'].'/forum/'.$id);if($ids)foreach($a->db->all('SELECT id FROM {topics} WHERE hidden=0 AND approved=1 AND deleted_at IS NULL AND (publish_at IS NULL OR publish_at<=?) AND forum_id IN ('.$a->db->listMarks($ids).') ORDER BY id LIMIT 45000',[I::now(),...$ids])as$t)$emit($a->config['base_url'].'/topic/'.$t['id']);echo '</urlset>';
    }
}
