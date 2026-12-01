<?php

namespace App\Support;

class InvoiceProrataFilter
{
    public static function only($query): void
    {
        $query->where(fn ($q) => $q->where('is_prorata', true)->orWhere('billing_type', 'prorata'));
    }

    public static function exclude($query): void
    {
        $query->where(fn ($q) => $q->where('is_prorata', false)->orWhereNull('is_prorata'))
            ->where(fn ($q) => $q->whereNull('billing_type')->orWhere('billing_type', '!=', 'prorata'));
    }
}
