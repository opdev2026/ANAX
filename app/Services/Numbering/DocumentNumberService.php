<?php

namespace App\Services\Numbering;

use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

/**
 * Issues human document numbers such as PO-2026-000001, locked per sequence and reset each year when configured.
 */
class DocumentNumberService
{
    public function next(string $documentType): string
    {
        return DB::transaction(function () use ($documentType): string {
            $sequence = DocumentSequence::query()
                ->where('document_type', $documentType)
                ->lockForUpdate()
                ->firstOrFail();

            $year = (int) now()->year;
            $number = $this->nextNumberFor($sequence, $year);

            // Query builder update: a number is issued on every document, so skip the activity log.
            DocumentSequence::query()->whereKey($sequence->getKey())->update([
                'next_number' => $number + 1,
                'current_year' => $year,
                'updated_at' => now(),
            ]);

            return $this->format((string) $sequence->prefix, $year, $number, (int) $sequence->padding);
        });
    }

    /**
     * Issues a number without a year, such as CUS-000123, for master data that is not dated (customer accounts).
     */
    public function nextWithoutYear(string $documentType): string
    {
        return DB::transaction(function () use ($documentType): string {
            $sequence = DocumentSequence::query()
                ->where('document_type', $documentType)
                ->lockForUpdate()
                ->firstOrFail();

            $number = max(1, (int) $sequence->next_number);

            DocumentSequence::query()->whereKey($sequence->getKey())->update([
                'next_number' => $number + 1,
                'updated_at' => now(),
            ]);

            return sprintf('%s-%0'.max(1, (int) $sequence->padding).'d', (string) $sequence->prefix, $number);
        });
    }

    /**
     * The number next() would issue now, without issuing it.
     */
    public function preview(DocumentSequence $sequence): string
    {
        $year = (int) now()->year;

        return $this->format((string) $sequence->prefix, $year, $this->nextNumberFor($sequence, $year), (int) $sequence->padding);
    }

    public function nextNumberFor(DocumentSequence $sequence, int $year): int
    {
        if ($sequence->reset_yearly && (int) $sequence->current_year !== $year) {
            return 1;
        }

        return max(1, (int) $sequence->next_number);
    }

    public function format(string $prefix, int $year, int $number, int $padding): string
    {
        return sprintf('%s-%d-%0'.max(1, $padding).'d', $prefix, $year, $number);
    }
}
