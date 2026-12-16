<?php

namespace App\Services\Customers;

use RuntimeException;

class CustomerException extends RuntimeException
{
    public static function holdReasonRequired(): self
    {
        return new self('A reason is required to place a customer on hold.');
    }

    public static function notOnHold(): self
    {
        return new self('Only a customer that is on hold can have its hold released.');
    }

    public static function notPendingApproval(): self
    {
        return new self('Only a wholesale account waiting for approval can be approved or rejected.');
    }

    public static function creditFieldsRequirePermission(): self
    {
        return new self('Only the owner can change a credit limit or payment terms.');
    }

    public static function creditRequestAlreadyPending(): self
    {
        return new self('This customer already has a credit request waiting for a decision.');
    }

    public static function mergeSameCustomer(): self
    {
        return new self('A customer cannot be merged into itself.');
    }

    public static function mergeHasBalance(): self
    {
        return new self('A duplicate with an open balance cannot be merged. Settle or move the balance first.');
    }

    public static function sellerNotAllowedToAssign(): self
    {
        return new self('Only users who can see all customers may assign a customer to another seller.');
    }

    public static function creditRequestNotPending(): self
    {
        return new self('This credit request is no longer waiting for a decision.');
    }

    public static function mergeHasTransactions(): self
    {
        return new self('A duplicate with sales or payments cannot be merged yet.');
    }

    public static function rejectionReasonRequired(): self
    {
        return new self('A reason is required to reject a wholesale account.');
    }
}
