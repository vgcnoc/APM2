<?php

namespace App\Support;

class InvoiceProrataFilter
{
    public static function only($query): void
    {
        $query->where(fn ($q) => $q->where('is_prorata', true)->orWhere('billing_type', 'prorata'))
            ->where(fn ($q) => $q->whereNull('billing_type')->orWhereNotIn('billing_type', ['upgrade', 'downgrade']));
    }

    public static function exclude($query): void
    {
        $query->where(function ($q) {
            $q->whereIn('billing_type', ['upgrade', 'downgrade'])
                ->orWhere(function ($regular) {
                    $regular->where(fn ($s) => $s->where('is_prorata', false)->orWhereNull('is_prorata'))
                        ->where(fn ($s) => $s->whereNull('billing_type')->orWhere('billing_type', '!=', 'prorata'));
                });
        });
    }
}
