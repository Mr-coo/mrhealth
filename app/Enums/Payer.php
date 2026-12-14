<?php

namespace App\Enums;

enum Payer: string
{
    case Umum = 'umum';
    case Bpjs = 'bpjs';

    public function label(): string
    {
        return $this === self::Umum ? 'Umum' : 'BPJS';
    }
}
