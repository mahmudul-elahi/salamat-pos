<?php

declare(strict_types=1);

namespace App\Enums;

enum FeedGroupEnum: string
{
    case Shop = 'shop';
    case Notification = 'notification';
    case History = 'history';

    public function title(): string
    {
        return match ($this) {
            self::Shop => 'Shop Group',
            self::Notification => 'Notifications Group',
            self::History => 'History Group',
        };
    }
}
