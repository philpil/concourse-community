<?php
declare(strict_types=1);
namespace Concourse\Support;

final class Markdown
{
    public static function escape(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function render(string $value):string
    {
        $code=[];$value=self::escape($value);$value=preg_replace_callback('/```[^\n]*\n(.*?)```/s',static function(array $m)use(&$code):string {$index=count($code);$code[]='<pre><code>'.$m[1].'</code></pre>';return "\0$index\0";},$value);
        $inline=static function(string $s):string {$s=preg_replace('/`([^`\n]+)`/','<code>$1</code>',$s);$s=preg_replace('/\*\*([^*\n]+)\*\*/','<strong>$1</strong>',$s);$s=preg_replace('/\*([^*\n]+)\*/','<em>$1</em>',$s);return preg_replace('/\[([^\]\n]+)\]\((https?:\/\/[^\s<>"\'()]+)\)/','<a href="$2" rel="nofollow noopener noreferrer">$1</a>',$s);};
        $html='';foreach(explode("\n",$value)as$line){if(preg_match('/^\x00(\d+)\x00$/',$line,$m))$html.=$code[(int)$m[1]];elseif(preg_match('/^#{1,3} (.*)$/',$line,$m))$html.='<h3>'.$inline($m[1]).'</h3>';elseif(str_starts_with($line,'&gt; '))$html.='<blockquote>'.$inline(substr($line,5)).'</blockquote>';elseif(preg_match('/^[-*] (.*)$/',$line,$m))$html.='<p>• '.$inline($m[1]).'</p>';elseif(trim($line)!=='')$html.='<p>'.$inline($line).'</p>';}
        return $html;
    }
}
