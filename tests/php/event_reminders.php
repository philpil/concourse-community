<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/app/bootstrap.php';
$app=new Concourse\App(null,false);
echo json_encode(['sent'=>(new Concourse\Support\EventReminders($app))->run(isset($argv[2])?(int)$argv[2]:null,isset($argv[1])?new DateTimeImmutable($argv[1]):null)]);
