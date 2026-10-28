<?php
declare(strict_types=1);
namespace Concourse\Support;

/** Security floor reviewed 2026-10-28 against php.net's 21 October advisories. */
final class Runtime
{
    public const MINIMUMS=['8.3'=>'8.3.36','8.4'=>'8.4.27','8.5'=>'8.5.12'];
    public static function supported(string $version=PHP_VERSION): bool
    {
        if(!preg_match('/^(8\.[345])\.(\d+)(?:$|[-+])/', $version,$m))return false;
        return isset(self::MINIMUMS[$m[1]])&&version_compare($version,self::MINIMUMS[$m[1]],'>=')&&!preg_match('/(?:alpha|beta|RC|dev)/i',$version);
    }
    public static function enforce(): void
    {
        if(self::supported())return;
        http_response_code(503);if(PHP_SAPI!=='cli')header('Content-Type: text/plain; charset=utf-8');
        echo "Security update required: use patched PHP 8.3.36+, 8.4.27+ or 8.5.12+. Upgrade the hosting runtime and restart all workers. Application code cannot mitigate PHP vulnerabilities that run before it starts.\n";
        exit(1);
    }
}
