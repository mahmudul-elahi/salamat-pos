<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The `contact_us.status` column is a string that the website APIs leave at its default, `1`,
 * so every message arrives as New.
 */
enum ContactMessageStatusEnum: string
{
    case New = '1';
    case Read = '2';
}
