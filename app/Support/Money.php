<?php

namespace App\Support;

class Money
{
    /** Whole rupiah as 'Rp 1.234.567' (negative: 'Rp -1.234.567'). */
    public static function rp(int $value): string
    {
        return 'Rp '.number_format($value, 0, ',', '.');
    }
}
