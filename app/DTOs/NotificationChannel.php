<?php

namespace App\DTOs;

enum NotificationChannel: string
{
    case WEB = 'web';
    case MOBILE = 'mobile';
    case BOTH = 'both';
}
