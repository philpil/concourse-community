<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__);$failed=false;
foreach(['app','public','bin','plugins','tests/php']as$directory){$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory,FilesystemIterator::SKIP_DOTS));foreach($iterator as$file)if($file->getExtension()==='php'){$command=escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file->getPathname());passthru($command,$status);if($status)$failed=true;}}
exit($failed?1:0);
