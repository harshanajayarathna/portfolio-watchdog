<?php

namespace App\Enums;

enum ActionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Edited = 'edited';
    case Dismissed = 'dismissed';
}
