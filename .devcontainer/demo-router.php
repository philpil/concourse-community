<?php
declare(strict_types=1);
// Only used by the opt-in development launcher. Production uses public/index.php.
if(getenv('CONCOURSE_DEMO_ENABLED')!=='1'){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
$config=getenv('CONCOURSE_CONFIG');
require_once __DIR__.'/DemoRequest.php';
// Refreshing the launcher updates this private file even if its worker is alive.
$originFile=dirname($config).'/origin.txt';
$url=is_file($originFile)?trim((string)file_get_contents($originFile)):(getenv('CONCOURSE_DEMO_URL')?:'');
try{$_SERVER=ConcourseDemoRequest::normalize($_SERVER,$url);}
catch(RuntimeException $error){http_response_code(400);header('Content-Type: text/plain; charset=utf-8');header('X-Content-Type-Options: nosniff');echo $error->getMessage()."\nRun the demo launcher with CONCOURSE_DEMO_URL set to your forwarded browser URL.\n";exit;}
if(($path==='/'||$path==='/demo/start')&&!is_file($config)){
    require dirname(__DIR__).'/app/bootstrap.php';
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'");
    $app=new Concourse\App();$error='';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        try{
            Concourse\Support\HttpError::check(($_SERVER['HTTP_ORIGIN']??$url)===$url,403,($_SERVER['HTTP_ORIGIN']??'')==='null'?'Open the forwarded demo URL in its own browser tab, refresh, and try again.':'Incorrect request origin.');
            Concourse\Support\HttpError::check((int)($_SERVER['CONTENT_LENGTH']??0)<10000&&is_string($_POST['csrf']??null)&&hash_equals($_SESSION['csrf'],$_POST['csrf']),403,'Reload the page and try again.');
            $password=Concourse\Support\Input::password($_POST['password']??null);
            Concourse\Support\HttpError::check(is_string($_POST['confirm']??null)&&hash_equals($password,$_POST['confirm']),400,'The passwords must match.');
            Concourse\Installer::install(['install_token'=>getenv('INSTALL_TOKEN'),'driver'=>'sqlite','prefix'=>'demo_','name'=>$_POST['name']??'Concourse Playground','base_url'=>$url,'username'=>'DemoOwner','email'=>'demo-owner@example.invalid','password'=>$password,'samples'=>true]);
            session_write_close();$_SESSION=[];
            $app=new Concourse\App();$app->set('registration','false');
            $app->set('announcement','A private demo with fictional sample data. Outgoing email is disabled.');
            $app->signIn($app->db->one('SELECT * FROM {users} WHERE is_owner=1'));
            header('Location: /#/admin');exit;
        }catch(Throwable $exception){http_response_code($exception instanceof Concourse\Support\HttpError?$exception->status:500);$error=$exception instanceof Concourse\Support\HttpError?$exception->getMessage():'Demo setup failed. See the private server log.';}
    }
    $h=[Concourse\Support\Markdown::class,'escape'];
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Try Concourse</title><link rel="stylesheet" href="/styles.css"></head><body><main style="max-width:740px;margin:50px auto;padding:20px"><p class="eyebrow">YOUR PRIVATE CONCOURSE DEMO</p><h1>Try the forum as its administrator.</h1><p>Sample members, discussions, clubs and pages are ready. Choose your own password to open the real admin panel. Outgoing email is disabled.</p><form class="card card-body" method="post" action="/demo/start"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><label class="field">Forum name<input name="name" required maxlength="80" value="Concourse Playground"></label><p>Your admin username is <strong>DemoOwner</strong>.</p><label class="field">Demo password<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label><label class="field">Confirm password<input type="password" name="confirm" required minlength="12" maxlength="72" autocomplete="new-password"></label><p>Use a temporary password of at least 12 characters.</p><p role="alert">'.$h($error).'</p><button class="button primary" type="submit">Open my admin panel</button></form></main></body></html>';exit;
}
if($path==='/demo/start'){header('Location: /#/admin');exit;}
return require dirname(__DIR__).'/public/router.php';
