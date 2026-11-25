<?php

namespace App\Enums;

enum MaintenanceCategory: string
{
    case Plumbing = 'plumbing';
    case Electrical = 'electrical';
    case Roofing = 'roofing';
    case Appliance = 'appliance';
    case Other = 'other';
}
