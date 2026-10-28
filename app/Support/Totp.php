<?php
declare(strict_types=1);
namespace Concourse\Support;

/** RFC 6238 SHA-1 TOTP. Secrets are encrypted at rest with the installation key. */
final class Totp
{
    public static function secret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        $result = '';
        foreach (str_split($bits, 5) as $chunk) $result .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
        return $result;
    }
    public static function code(string $secret, ?int $time = null): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split($secret) as $char) {
            $index = strpos($alphabet, $char);
            if ($index === false) throw new \InvalidArgumentException('Invalid TOTP secret.');
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }
        $key = ''; foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $key .= chr(bindec($chunk));
        $counter = intdiv($time ?? time(), 30);
        $hash = hash_hmac('sha1', pack('N2', intdiv($counter, 4294967296), $counter % 4294967296), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
    }
    public static function counter(string $secret,mixed $code,?int $time=null): ?int
    {
        if(!is_string($code)||preg_match('/^\d{6}$/D',$code)!==1)return null;
        foreach([0,-30,30]as$offset)if(hash_equals(self::code($secret,($time??time())+$offset),$code))return intdiv(($time??time())+$offset,30);
        return null;
    }
    public static function verify(string $secret,mixed $code,?int $time=null): bool { return self::counter($secret,$code,$time)!==null; }
    public static function encrypt(string $secret, string $key): string
    {
        $iv = random_bytes(12); $tag = '';
        $encrypted = openssl_encrypt($secret, 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv, $tag);
        if ($encrypted === false) throw new \RuntimeException('Secret encryption failed.');
        return base64_encode($iv . $tag . $encrypted);
    }
    public static function decrypt(string $value, string $key): string
    {
        $bytes = base64_decode($value, true);
        if ($bytes === false || strlen($bytes) < 29) throw new \RuntimeException('Invalid encrypted secret.');
        $decoded = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16));
        if ($decoded === false) throw new \RuntimeException('Unable to decrypt secret.');
        return $decoded;
    }
}
