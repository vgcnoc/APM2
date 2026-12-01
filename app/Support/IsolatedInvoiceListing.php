<?php

namespace App\Support;

class IsolatedInvoiceListing
{
    /** Retain one invoice per customer, preferring the most recent outstanding invoice. */
    public static function onePerCustomer($query): void
    {
        $representativeIds = (clone $query)->reorder()
            ->selectRaw("COALESCE(MAX(CASE WHEN invoices.status IN ('unpaid', 'partial', 'overdue') THEN invoices.id END), MAX(invoices.id))")
            ->groupBy('invoices.customer_id');
        $query->whereIn('invoices.id', $representativeIds);
    }
}
