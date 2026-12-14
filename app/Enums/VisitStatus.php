<?php

namespace App\Enums;

enum VisitStatus: string
{
    case Terdaftar = 'terdaftar';
    case Diperiksa = 'diperiksa';
    case SelesaiPeriksa = 'selesai_periksa';
    case Farmasi = 'farmasi';
    case Dibayar = 'dibayar';
    case KlaimBpjs = 'klaim_bpjs';
    case Batal = 'batal';

    public function label(): string
    {
        return match ($this) {
            self::Terdaftar => 'Terdaftar',
            self::Diperiksa => 'Sedang diperiksa',
            self::SelesaiPeriksa => 'Selesai periksa',
            self::Farmasi => 'Di farmasi',
            self::Dibayar => 'Dibayar',
            self::KlaimBpjs => 'Klaim BPJS',
            self::Batal => 'Batal',
        };
    }

    /** Statuses after which a visit no longer blocks a new registration. */
    public static function closed(): array
    {
        return [self::Dibayar, self::KlaimBpjs, self::Batal];
    }
}
