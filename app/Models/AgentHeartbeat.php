<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentHeartbeat extends Model
{
    use HasFactory;

    public $timestamps = false; // append-only; received_at is the time

    protected $guarded = ['id'];

    protected $casts = [
        'recent_errors'      => 'array',
        'folders_accessible' => 'boolean',
        'received_at'        => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
