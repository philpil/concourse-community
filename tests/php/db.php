<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__,2).'/app/bootstrap.php';
$config=require (getenv('CONCOURSE_CONFIG')?:ROOT.'/config/local.php');
$db=new Concourse\Database($config['database']);
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$statement=$db->run($input['sql'],$input['params']??[]);
echo json_encode(['rows'=>$statement->columnCount()?$statement->fetchAll():[],'changed'=>$statement->rowCount()],JSON_THROW_ON_ERROR);
