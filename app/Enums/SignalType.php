<?php

namespace App\Enums;

enum SignalType: string
{
    case LateRent = 'late_rent';
    case RepeatMaintenance = 'repeat_maintenance';
    case InspectionDue = 'inspection_due';
    case LeaseExpiry = 'lease_expiry';
    case ComplianceDue = 'compliance_due';
}
