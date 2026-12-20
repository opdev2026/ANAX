<?php

namespace App\Events;

use App\Models\Lot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reservations on a lot were released (the lot expired or was put on hold). Phase 09 re-allocates the demand from other
 * lots or backorders it, and tells the seller.
 *
 * $reservations: list of {reservation_id, reservable_type, reservable_id, product_id, qty}.
 */
class LotReservationsReleased
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{reservation_id: int, reservable_type: string, reservable_id: int, product_id: int, qty: float}>  $reservations
     */
    public function __construct(
        public Lot $lot,
        public array $reservations,
        public string $reason,
    ) {}
}
