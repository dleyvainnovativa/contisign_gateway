<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid', 'client_id', 'agent_id', 'template_id',
        'original_filename', 'original_relative_path', 'storage_path',
        'mime_type', 'file_size', 'sha256', 'page_count', 'status',
        'external_document_id', 'external_unikey', 'external_contract_id',
        'external_person_id', 'upload_attempts', 'last_error_code',
        'last_error_message', 'rejected_reason', 'next_retry_at',
        'duplicate_of', 'received_at', 'registered_at', 'archived_at',
    ];

    protected $casts = [
        'status'        => DocumentStatus::class,
        'file_size'     => 'integer',
        'page_count'    => 'integer',
        'upload_attempts' => 'integer',
        'next_retry_at' => 'datetime',
        'received_at'   => 'datetime',
        'registered_at' => 'datetime',
        'archived_at'   => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(DocumentAttempt::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DocumentEvent::class);
    }

    /* ---- Query scopes ---- */

    public function scopeStatus(Builder $q, DocumentStatus $status): Builder
    {
        return $q->where('status', $status->value);
    }

    /** Documents due for a retry attempt now. */
    public function scopeDueForRetry(Builder $q): Builder
    {
        return $q->where('status', DocumentStatus::RetryScheduled->value)
                 ->whereNotNull('next_retry_at')
                 ->where('next_retry_at', '<=', now());
    }
}
