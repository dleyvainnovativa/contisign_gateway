<?php

namespace App\Models;

use App\Enums\AgentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class Agent extends Model
{
    use HasFactory, SoftDeletes, HasApiTokens;

    protected $fillable = [
        'uuid', 'client_id', 'name', 'hostname', 'app_version', 'status',
        'applied_config_version', 'last_heartbeat_at', 'pending_local_files',
        'awaiting_result_files', 'available_disk_bytes', 'enabled',
    ];

    protected $casts = [
        'status'            => AgentStatus::class,
        'last_heartbeat_at' => 'datetime',
        'enabled'           => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(fn (Agent $a) => $a->uuid ??= (string) Str::uuid());
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(AgentSetting::class);
    }

    public function heartbeats(): HasMany
    {
        return $this->hasMany(AgentHeartbeat::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
