<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Purchase order lifecycle (spec 05 §3). Transitions are checked by canTransitionTo() and enforced in
 * PurchaseOrderService, so an illegal move is refused before anything is written.
 */
enum PurchaseOrderState: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case AwaitingApproval = 'awaiting_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case PartlyReceived = 'partly_received';
    case Received = 'received';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    /**
     * The states this one may move to. The revision paths (Approved or Sent back to AwaitingApproval, and Sent back
     * to Approved for an automatic re-send) are added to the spec's map for the Revise action.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::AwaitingApproval, self::Approved, self::Cancelled],
            self::AwaitingApproval => [self::Approved, self::Draft, self::Cancelled],
            self::Approved => [self::Sent, self::AwaitingApproval, self::Cancelled],
            self::Sent => [self::PartlyReceived, self::Received, self::Cancelled, self::AwaitingApproval, self::Approved],
            self::PartlyReceived => [self::Received, self::Closed],
            self::Received => [self::Closed],
            self::Closed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * Only a draft can change its lines and charges; later edits go through Revise.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /**
     * Sent or partly received: quantities are still expected from the vendor.
     */
    public function isOpenForReceiving(): bool
    {
        return in_array($this, [self::Sent, self::PartlyReceived], true);
    }

    /**
     * Not yet closed or cancelled: the PO still counts as an open commitment.
     */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Closed, self::Cancelled], true);
    }

    /**
     * @return list<self>
     */
    public static function openStates(): array
    {
        return [self::Approved, self::Sent, self::PartlyReceived, self::Received];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::AwaitingApproval => 'Awaiting approval',
            self::Approved => 'Approved',
            self::Sent => 'Sent',
            self::PartlyReceived => 'Partly received',
            self::Received => 'Received',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::AwaitingApproval => 'warning',
            self::Approved => 'info',
            self::Sent => 'primary',
            self::PartlyReceived => 'warning',
            self::Received => 'success',
            self::Closed => 'gray',
            self::Cancelled => 'danger',
        };
    }
}
