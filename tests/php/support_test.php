<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/app/bootstrap.php';
use Concourse\Support\Runtime;
use Concourse\Support\Totp;
use Concourse\Support\Input;
$checks=0;
$check=static function(bool $ok)use(&$checks):void{if(!$ok)throw new RuntimeException('Security support assertion failed.');$checks++;};
foreach(['8.3.36','8.3.37','8.4.27','8.4.27-1ubuntu1','8.5.12']as$v)$check(Runtime::supported($v));
foreach(['8.2.35','8.3.35','8.4.26','8.5.11','8.5.12RC1','8.6.0RC4','9.0.0','garbage']as$v)$check(!Runtime::supported($v));
$secret='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';$check(Totp::code($secret,59)==='287082');$check(Totp::verify($secret,'287082',59));$check(!Totp::verify($secret,'000000',59));
$key=bin2hex(random_bytes(32));$encrypted=Totp::encrypt($secret,$key);$check(Totp::decrypt($encrypted,$key)===$secret);
try{Totp::decrypt($encrypted.'junk',$key);$check(false);}catch(RuntimeException $expected){$checks++;}
foreach(["https://user@example.com",'javascript:alert(1)',"https://example.com/\r\nX-Injected: yes",'data:text/html,hi']as$url)try{Input::safeUrl($url);$check(false);}catch(Concourse\Support\HttpError $expected){$checks++;}
$check(Input::safeUrl('https://example.com/path')==='https://example.com/path');
try{Input::password("long-password\0bad");$check(false);}catch(Concourse\Support\HttpError $expected){$checks++;}
echo "$checks runtime, cryptography and input assertions passed.\n";
