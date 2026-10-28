<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/app/bootstrap.php';
$path=getenv('CONCOURSE_CONFIG');if(!$path||!str_starts_with(basename(dirname($path)),'concourse-php-test-'))throw new RuntimeException('Only isolated HTTP test configurations may be cleaned.');
$app=new Concourse\App(null,false);if(!preg_match('/^qa_[a-f0-9]{6}_$/D',$app->db->prefix))throw new RuntimeException('Unexpected test prefix.');
$assets=$app->db->all('SELECT storage_name FROM {assets}');
if($app->db->driver==='mysql')foreach(array_reverse(array_keys(Concourse\Schema::tables()))as$table)$app->db->run("DROP TABLE {{$table}}");
echo json_encode(['assets'=>array_column($assets,'storage_name'),'sessions'=>$app->sessionNamespace()],JSON_THROW_ON_ERROR);
