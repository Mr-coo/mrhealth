<?php

namespace App\Accounting\Exceptions;

class ClosedPeriodException extends AccountingException
{
    public static function forMonth(int $year, int $month): self
    {
        return new self(sprintf('Periode %02d/%d sudah ditutup. Jurnal tidak dapat diposting atau dibalik pada periode ini.', $month, $year));
    }
}
