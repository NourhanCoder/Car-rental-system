<?php

namespace App\Enums;

enum CarStatus: string
{
    case AVAILABLE = 'available';

    case MAINTENANCE = 'maintenance';
}