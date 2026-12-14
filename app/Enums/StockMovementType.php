<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Dispense = 'dispense';
    case Purchase = 'purchase';
    case Reversal = 'reversal';
}
