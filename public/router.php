<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
// Build the static allowlist from trusted source filenames, never from a request path.
$assets=[];foreach(scandir(__DIR__)as$file)if(preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.(?:css|js|svg)$/D',$file))$assets['/'.$file]=true;
if(isset($assets[$path]))return false;
require __DIR__.'/index.php';
