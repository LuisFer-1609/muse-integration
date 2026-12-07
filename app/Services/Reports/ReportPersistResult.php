<?php

namespace App\Services\Reports;

readonly class ReportPersistResult
{
    public function __construct(
        public bool $stored,
        public ?string $reportId = null,
        public ?int $statusCode = null,
        public ?string $error = null,
    ) {}
}
