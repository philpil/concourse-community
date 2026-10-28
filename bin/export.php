<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
$app=new Concourse\App(null,false);if(!$app->db)throw new RuntimeException('Install the forum first.');
$destination=$argv[1]??null;if(!$destination)throw new RuntimeException('Usage: php bin/export.php /private/path/forum-export.json');
$data=['format'=>'concourse-php','version'=>Concourse\Schema::VERSION,'created_at'=>gmdate('c'),'tables'=>[]];
$app->db->pdo->beginTransaction();
try{foreach(array_keys(Concourse\Schema::tables())as$table)$data['tables'][$table]=$app->db->all("SELECT * FROM {{$table}}");$app->db->pdo->commit();}catch(Throwable $e){if($app->db->pdo->inTransaction())$app->db->pdo->rollBack();throw $e;}
if(file_put_contents($destination,json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),LOCK_EX)===false)throw new RuntimeException('Export failed.');chmod($destination,0600);echo "Database export written. Also back up config/local.php and storage/uploads. Treat the export as private.\n";
