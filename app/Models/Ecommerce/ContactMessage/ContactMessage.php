<?php

declare(strict_types=1);

namespace App\Models\Ecommerce\ContactMessage;

use App\Enums\ContactMessageStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A message sent from a website's contact form. The website APIs (tekzo-api, salamat-api)
 * write these rows; the POS only reads them, marks them read and deletes them.
 */
class ContactMessage extends Model
{
    use SoftDeletes;

    #[\Override]
    protected $table = 'contact_us';

    #[\Override]
    protected $fillable = [
        'name',
        'phone',
        'email',
        'subject',
        'message',
        'status',
    ];

    #[\Override]
    protected $attributes = [
        'status' => '1',
    ];

    #[\Override]
    protected $casts = [
        'status' => ContactMessageStatusEnum::class,
    ];
}
