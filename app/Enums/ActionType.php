<?php

namespace App\Enums;

enum ActionType: string
{
    case EmailOwner = 'email_owner';
    case TextTenant = 'text_tenant';
    case BookInspection = 'book_inspection';
    case CreateTask = 'create_task';
    case NoAction = 'no_action';
}
