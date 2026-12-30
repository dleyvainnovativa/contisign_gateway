<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentSetting extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['enabled' => 'boolean'];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** Bump the version so the agent knows to refresh on its next heartbeat. */
    public function bumpVersion(): void
    {
        $this->increment('config_version');
    }
}
