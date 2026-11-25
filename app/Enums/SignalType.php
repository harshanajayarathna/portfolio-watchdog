<?php

namespace App\Enums;

enum SignalType: string
{
    case LateRent = 'late_rent';
    case RepeatMaintenance = 'repeat_maintenance';
    case InspectionDue = 'inspection_due';
    case LeaseExpiry = 'lease_expiry';
    case ComplianceDue = 'compliance_due';

    public function label(): string
    {
        return match ($this) {
            self::LateRent => 'Late rent',
            self::RepeatMaintenance => 'Repeat maintenance',
            self::InspectionDue => 'Inspection due',
            self::LeaseExpiry => 'Lease ending',
            self::ComplianceDue => 'Healthy Homes compliance',
        };
    }
}
