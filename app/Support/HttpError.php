<?php
declare(strict_types=1);
namespace Concourse\Support;

final class HttpError extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message) { parent::__construct($message); }
    public static function check(bool $condition, int $status, string $message): void
    {
        if (!$condition) throw new self($status, $message);
    }
}
