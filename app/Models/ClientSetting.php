<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientSetting extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'allowed_extensions'       => 'array',
        'reject_duplicate_content' => 'boolean',
        'processing_paused'        => 'boolean',
        'processing_hours_start'   => 'datetime:H:i',
        'processing_hours_end'     => 'datetime:H:i',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function assignedTemplate(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'assigned_template_id');
    }
}
