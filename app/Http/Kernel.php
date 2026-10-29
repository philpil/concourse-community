<?php
declare(strict_types=1);
namespace Concourse\Http;

use Concourse\App;
use Concourse\Domain\Accounts;
use Concourse\Domain\Admin;
use Concourse\Domain\Assets;
use Concourse\Domain\Community;
use Concourse\Domain\Forums;
use Concourse\Domain\Publishing;
use Concourse\Support\HttpError;

final class Kernel
{
    public static function register(App $app):void
    {
        (new Accounts($app))->register();if(!$app->db)return;
        $app->plugins=new \Concourse\Plugins\Manager($app);
        foreach([Assets::class,Forums::class,Community::class,Publishing::class,Admin::class,\Concourse\Domain\Customization::class,\Concourse\Domain\MemberControls::class,\Concourse\Domain\Rewards::class,\Concourse\Domain\Site::class,\Concourse\Domain\Plugins::class]as$class)(new $class($app))->register();
        $app->plugins->boot();
    }
    public static function run():void
    {
        header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');header('X-Frame-Options: DENY');header('Permissions-Policy: camera=(), microphone=(), geolocation=()');header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");header('Cache-Control: private, no-store');
        try{
            $app=new App();if($app->config){$configured=parse_url($app->config['base_url']);$host=parse_url('http://'.($_SERVER['HTTP_HOST']??''));$expectedPort=(int)($configured['port']??($configured['scheme']==='https'?443:80));$actualPort=(int)($host['port']??$expectedPort);HttpError::check(is_array($host)&&strtolower($host['host']??'')===strtolower($configured['host'])&&$actualPort===$expectedPort&&!isset($host['user'])&&!isset($host['pass']),400,'Request host does not match this installation.');}$path=rawurldecode(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/');$base=$app->basePath();if($base!==''&&str_starts_with($path,$base.'/'))$path=substr($path,strlen($base));if($path==='/index.php')$path='/';HttpError::check(!str_contains($path,"\0")&&!preg_match('~^/(?:\.[^/]*|app|config|storage|bin|tests|docs|deploy|languages|vendor|plugins)(?:/|$)~i',$path)&&!preg_match('~(?:^|/)\.\.?(?:/|$)~',$path),404,'Page not found.');
            if(str_starts_with($app->config['base_url']??'','https://'))header('Strict-Transport-Security: max-age=31536000');
            self::register($app);
            if(!str_starts_with($path,'/api/')){(new Pages($app))->render($path);return;}
            $method=$_SERVER['REQUEST_METHOD']??'GET';$body=[];
            if($app->bearer)HttpError::check(in_array(in_array($method,['GET','HEAD'],true)?'read':'write',$app->scopes,true),403,'API token scope does not permit this operation.');
            if(!in_array($method,['GET','HEAD'],true)){
                if(!$app->bearer)HttpError::check(is_string($_SERVER['HTTP_X_CSRF_TOKEN']??null)&&hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']),403,'Your session expired. Reload and try again.');
                $origin=$_SERVER['HTTP_ORIGIN']??null;if($origin){if($app->config){$parts=parse_url($app->config['base_url']);$allowed=[$parts['scheme'].'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'')];}else{$host=$_SERVER['HTTP_HOST']??'';$allowed=['http://'.$host,'https://'.$host];}HttpError::check(in_array($origin,$allowed,true),403,'Request origin is not allowed.');}
                if($app->db)$app->limit('write:'.($app->user['id']??session_id()).':'.($_SERVER['REMOTE_ADDR']??''),180,60);
                HttpError::check(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))==='application/json',415,'Send application/json.');$limit=$path==='/api/assets'?12*1024*1024:512*1024;$raw=file_get_contents('php://input',false,null,0,$limit+1);HttpError::check($raw!==false&&strlen($raw)<=$limit,413,'Request too large.');$body=json_decode($raw,true);HttpError::check(is_array($body)&&str_starts_with(ltrim($raw),'{'),400,'Send a JSON object.');
            }
            $result=$app->dispatch($method,$path,$body,$_GET);header('Content-Type: application/json; charset=utf-8');
            // This is JSON with nosniff, not HTML; HEX flags also make embedded metacharacters inert.
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode($result??['ok'=>true],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        }catch(\Throwable $error){
            $status=$error instanceof HttpError?$error->status:500;$message=$status===500?'An unexpected server error occurred.':$error->getMessage();
            if($error instanceof \PDOException&&in_array((string)$error->getCode(),['23000','23505'],true)){$status=409;$message='That name, email or action already exists.';}
            if($status===500)error_log((string)$error);if(isset($app))try{$message=(new \Concourse\Support\Languages($app))->text($message);}catch(\Throwable $ignored){}http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>$message]);
        }
    }
}
