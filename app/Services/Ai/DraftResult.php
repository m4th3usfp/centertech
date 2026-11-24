<?php

namespace App\Services\Ai;

final class DraftResult
{
    public function __construct(
        public readonly string $message,
        public readonly ?float $confidence = null,
        public readonly ?string $reason = null,
    ) {}
}
