<?php

namespace App\Enums;

enum PurchaseOrderStatus: string
{
    case Imported = 'imported';
    case PartiallyDelivered = 'partially_delivered';
    case FullyDelivered = 'fully_delivered';
    case Cancelled = 'cancelled';
}
