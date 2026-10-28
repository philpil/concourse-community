<?php
declare(strict_types=1);

/** Canonical origin comes from the CLI launcher, never from a request header. */
final class ConcourseDemoRequest
{
    public static function validateUrl(string $url): string
    {
        $parts=parse_url($url);
        if(!is_array($parts)||!in_array($parts['scheme']??'',['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!in_array($parts['path']??'',['','/'],true)||preg_match('/[\x00-\x20\x7f]/',$url))throw new RuntimeException('Invalid demo URL: use a complete HTTP/HTTPS origin without credentials, a path, query or fragment.');
        return rtrim($url,'/');
    }

    public static function normalize(array $server,string $url): array
    {
        $url=self::validateUrl($url);$parts=parse_url($url);
        $authority=strtolower($parts['host']).(isset($parts['port'])?':'.$parts['port']:'');
        $host=strtolower($server['HTTP_HOST']??'');$forwarded=strtolower($server['HTTP_X_FORWARDED_HOST']??'');
        $loopback=in_array($server['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
        $localHost=(bool)preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/D',$host);
        $codespaces=$parts['scheme']==='https'&&str_ends_with(strtolower($parts['host']),'.app.github.dev');
        // Codespaces may connect locally with a rewritten Host. An explicitly
        // supplied forwarded hostname must still match our CLI-configured origin.
        $proxy=$codespaces&&$loopback&&$localHost&&($forwarded===''||hash_equals($authority,$forwarded));
        if(!hash_equals($authority,$host)&&!$proxy)throw new RuntimeException('Incorrect demo host.');
        // The Codespaces proxy can preserve Host while rewriting a same-origin
        // browser Origin to the backend localhost origin. Scope this translation
        // to a loopback peer, our configured Codespaces host and the SAPI port.
        $port=filter_var($server['SERVER_PORT']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        $internalOrigins=[];
        if($port!==false&&$port!==null)foreach(['http','https']as$scheme)foreach(['localhost','127.0.0.1','[::1]']as$local)$internalOrigins[]=$scheme.'://'.$local.(((int)$port===($scheme==='https'?443:80))?'':':'.$port);
        if($codespaces&&$loopback&&($forwarded===''||hash_equals($authority,$forwarded))&&in_array(strtolower($server['HTTP_ORIGIN']??''),$internalOrigins,true))$server['HTTP_ORIGIN']=$url;
        $server['HTTP_HOST']=$authority;
        if($parts['scheme']==='https')$server['HTTPS']='on';
        return $server;
    }
}
