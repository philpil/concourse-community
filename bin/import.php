<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
$app=new Concourse\App(null,false);if(!$app->db)throw new RuntimeException('Configure a fresh installation first.');
$path=$argv[1]??null;if(!$path||!is_file($path))throw new RuntimeException('Usage: php bin/import.php /private/path/forum-export.json --replace-empty');
if(($argv[2]??'')!=='--replace-empty')throw new RuntimeException('Pass --replace-empty only for a fresh installation; existing forum content will never be overwritten.');
if((int)$app->db->scalar('SELECT COUNT(*) FROM {users}')>1||(int)$app->db->scalar('SELECT COUNT(*) FROM {topics}')>1)throw new RuntimeException('Target is not an empty installation.');
$data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);if(($data['format']??'')!=='concourse-php'||($data['version']??0)!==Concourse\Schema::VERSION)throw new RuntimeException('Export format/schema does not match.');
$app->db->transaction(function()use($app,$data):void{foreach(array_reverse(array_keys(Concourse\Schema::tables()))as$table)$app->db->run("DELETE FROM {{$table}}");foreach(array_keys(Concourse\Schema::tables())as$table)foreach($data['tables'][$table]??[]as$row)$app->db->insert($table,$row);});
echo "Imported matching Concourse export. Restore the original app_key and uploaded files before opening the site. Native Invision exports require a separate mapping converter.\n";
