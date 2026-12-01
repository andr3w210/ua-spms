<?php

namespace App\Enums;

enum ItemClassification: string
{
    case Supply = 'supply';
    case SemiExpendableLow = 'semi_expendable_low';
    case SemiExpendableHigh = 'semi_expendable_high';
    case Ppe = 'ppe';
}
