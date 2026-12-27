<?php

declare(strict_types=1);

namespace App\Enums;

enum FeedGroupEnum: string
{
    case Shop = 'shop';
    case Notification = 'notification';
    case History = 'history';
}
