<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Opening = 'opening';
    case Dispense = 'dispense';
    case Purchase = 'purchase';
    case Reversal = 'reversal';
}
