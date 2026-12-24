<?php

namespace App\Enums;

enum SeasonStatus: string
{
    case Draft = 'draft';
    case InProgress = 'in_progress';
    case Completed = 'completed';
}
