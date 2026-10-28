<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/bootstrap.php';
$app=new Concourse\App(null,false);Concourse\Http\Kernel::register($app);
echo json_encode(array_map(static fn(array $route):array=>['method'=>$route[0],'pattern'=>$route[1],'permission'=>$route[3]],$app->routes),JSON_THROW_ON_ERROR);
