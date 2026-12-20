<?php

namespace App\Contracts\Trace;

/**
 * A stock document that sends goods to a customer (a sales order, a POS sale, a shipment). Phases 09–11 implement it.
 * LotTraceService reads it from a movement's source to list the customers who received a lot.
 */
interface HasTraceCustomer
{
    /**
     * The customer the goods went to, or null for an anonymous sale.
     */
    public function traceCustomerId(): ?int;

    /**
     * The document number shown to the user, e.g. SO-2026-000123.
     */
    public function traceDocumentLabel(): string;

    /**
     * The invoice the goods were billed on, or null while not invoiced.
     */
    public function traceInvoiceId(): ?int;
}
