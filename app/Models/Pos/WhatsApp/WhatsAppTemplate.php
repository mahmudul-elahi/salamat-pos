<?php

namespace App\Models\Pos\WhatsApp;

use App\Models\Common\BaseModel;

class WhatsAppTemplate extends BaseModel
{
    #[\Override]
    protected $table = 'whatsapp_templates';

    #[\Override]
    protected $fillable = [
        'wa_template_id',
        'name',
        'language',
        'category',
        'status',
        'components',
    ];

    #[\Override]
    protected $casts = [
        'components' => 'array',
    ];
}
