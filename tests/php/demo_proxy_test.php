<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/.devcontainer/DemoRequest.php';
$url='https://sample-codespace-8080.app.github.dev';$host=parse_url($url,PHP_URL_HOST);$count=0;
$cases=[
    [['HTTP_HOST'=>$host,'REMOTE_ADDR'=>'203.0.113.1'],true],
    [['HTTP_HOST'=>'localhost:8080','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_HOST'=>$host],true],
    [['HTTP_HOST'=>'127.0.0.1:8080','REMOTE_ADDR'=>'127.0.0.1'],true],
    [['HTTP_HOST'=>'[::1]:8080','REMOTE_ADDR'=>'::1','HTTP_X_FORWARDED_HOST'=>$host],true],
    [['HTTP_HOST'=>'evil.invalid','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_HOST'=>$host],false],
    [['HTTP_HOST'=>'localhost:8080','REMOTE_ADDR'=>'203.0.113.1','HTTP_X_FORWARDED_HOST'=>$host],false],
    [['HTTP_HOST'=>'localhost:8080','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_HOST'=>'evil.invalid'],false],
    [['HTTP_HOST'=>'localhost:8080','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_HOST'=>$host.', evil.invalid'],false],
    [['HTTP_HOST'=>'localhost:8080','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_HOST'=>'evil.invalid, '.$host],false],
    [['HTTP_HOST'=>'evil.invalid','REMOTE_ADDR'=>'203.0.113.1'],false],
];
foreach($cases as[$server,$expected]){
    try{$normal=ConcourseDemoRequest::normalize($server,$url);$actual=true;}
    catch(RuntimeException){$actual=false;}
    if($actual!==$expected)throw new RuntimeException('Unexpected proxy-host decision for case '.$count);
    if($actual&&($normal['HTTP_HOST']!==$host||$normal['HTTPS']!=='on'))throw new RuntimeException('Canonical HTTPS origin was not retained.');
    $count++;
}
foreach(['https://user@example.com','https://user:pass@example.com','https://example.com/path','https://example.com?x=1','https://example.com#x',"https://example.com\r\nBad: x",'javascript:alert(1)'] as$invalid){
    try{ConcourseDemoRequest::validateUrl($invalid);throw new LogicException('Unsafe demo URL accepted.');}catch(RuntimeException){$count++;}
}
try{ConcourseDemoRequest::normalize(['HTTP_HOST'=>'localhost:8080','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_HOST'=>'example.com'],'https://example.com');throw new LogicException('Proxy alias leaked outside Codespaces.');}catch(RuntimeException){$count++;}
foreach([
    ['http://localhost:8080','127.0.0.1',8080,true],
    ['https://localhost:8080','127.0.0.1',8080,true],
    ['http://127.0.0.1:8080','127.0.0.1',8080,true],
    ['http://[::1]:8080','::1',8080,true],
    ['http://localhost:9999','127.0.0.1',8080,false],
    ['http://localhost:8080','203.0.113.1',8080,false],
    ['https://evil.invalid','127.0.0.1',8080,false],
    ['null','127.0.0.1',8080,false],
    ['http://localhost:8080/path','127.0.0.1',8080,false],
    ['http://localhost:8080','127.0.0.1',null,false],
]as[$origin,$peer,$port,$translate]){
    $server=['HTTP_HOST'=>$host,'REMOTE_ADDR'=>$peer,'SERVER_PORT'=>$port,'HTTP_ORIGIN'=>$origin];
    $normal=ConcourseDemoRequest::normalize($server,$url);
    if($normal['HTTP_ORIGIN']!==($translate?$url:$origin))throw new RuntimeException('Unexpected proxy-origin translation for case '.$count);
    $count++;
}
echo "Demo proxy: $count origin/host security checks passed.\n";
