<?php

namespace App\Services\Approvals;

/**
 * A resolved approval limit. Null on a dimension means that dimension is unlimited.
 */
final readonly class ApprovalLimit
{
    public function __construct(
        public ?int $maxValueCents,
        public ?float $maxPercent,
    ) {}

    public function covers(?int $valueCents, ?float $percent): bool
    {
        $coversValue = $this->maxValueCents === null || $valueCents === null || $valueCents <= $this->maxValueCents;
        $coversPercent = $this->maxPercent === null || $percent === null || $percent <= $this->maxPercent;

        return $coversValue && $coversPercent;
    }
}
