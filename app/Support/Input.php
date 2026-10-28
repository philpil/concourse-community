<?php
declare(strict_types=1);
namespace Concourse\Support;

final class Input
{
    public static function text(mixed $value, string $label, int $max = 200, int $min = 1): string
    {
        HttpError::check(is_string($value), 400, "$label is required.");
        HttpError::check(!preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u',$value),400,"$label contains unsupported control characters.");
        $value = trim($value);
        HttpError::check(mb_strlen($value) >= $min && mb_strlen($value) <= $max, 400, "$label must contain {$min}–{$max} characters.");
        return $value;
    }
    public static function id(mixed $value, string $label = 'ID', int $min = 1, int $max = PHP_INT_MAX): int
    {
        HttpError::check(is_int($value) || is_string($value) && preg_match('/^\d+$/D', $value) === 1, 400, "Invalid $label.");
        $number = filter_var($value, FILTER_VALIDATE_INT);
        HttpError::check($number !== false && $number >= $min && $number <= $max, 400, "Invalid $label.");
        return $number;
    }
    public static function email(mixed $value): string
    {
        $email = mb_strtolower(self::text($value, 'Email', 254));
        HttpError::check(filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 400, 'Enter a valid email address.');
        return $email;
    }
    public static function username(mixed $value): string
    {
        $value = self::text($value, 'Username', 40, 3);
        HttpError::check(preg_match('/^[\p{L}\p{N}_ .-]+$/uD', $value) === 1, 400, 'Use letters, numbers, spaces, underscores, dots or hyphens in usernames.');
        return $value;
    }
    public static function choice(mixed $value, array $values, string $label = 'option'): string
    {
        HttpError::check(is_string($value) && in_array($value, $values, true), 400, "Invalid $label.");
        return $value;
    }
    public static function password(mixed $value): string
    {
        HttpError::check(is_string($value) && strlen($value) >= 12 && strlen($value) <= 72 && !str_contains($value,"\0"), 400, 'Use a password of 12–72 bytes.');
        return $value;
    }
    public static function color(mixed $value): string
    {
        HttpError::check(is_string($value) && preg_match('/^#[a-f0-9]{6}$/iD', $value) === 1, 400, 'Use a six-digit hex colour.');
        return $value;
    }
    public static function json(mixed $value, array $fallback = []): array
    {
        if (is_array($value)) return $value;
        if (!is_string($value)) return $fallback;
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : $fallback;
    }
    public static function page(array $query, int $size = 25): array
    {
        $page = self::id($query['page'] ?? 1, 'page', 1, 100000);
        return ['page' => $page, 'size' => $size, 'offset' => ($page - 1) * $size];
    }
    public static function now(): string { return gmdate('Y-m-d\TH:i:s\Z'); }
    public static function token(): string { return bin2hex(random_bytes(32)); }
    public static function date(mixed $value, string $label = 'date'): string
    {
        HttpError::check(is_string($value) && strlen($value)<=80 && strtotime($value) !== false, 400, "Invalid $label.");
        return gmdate('Y-m-d\TH:i:s\Z', strtotime($value));
    }
    public static function safeUrl(mixed $value, bool $empty = false): string
    {
        $url = self::text($value ?? '', 'URL', 2048, $empty ? 0 : 1);
        if ($empty && $url === '') return '';
        $parts = parse_url($url);
        HttpError::check(is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) && !preg_match('/[\x00-\x20\x7f]/',$url), 400, 'Use a complete http:// or https:// URL.');
        return $url;
    }
}
