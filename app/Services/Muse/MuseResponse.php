<?php

namespace App\Services\Muse;

readonly class MuseResponse
{
    /**
     * @param  list<string>  $guardrailFlags
     */
    public function __construct(
        public string $reply,
        public string $status,
        public bool $escalated = false,
        public ?string $escalationReason = null,
        public array $guardrailFlags = [],
        public int $latencyMs = 0,
        public ?string $error = null,
    ) {}
}
