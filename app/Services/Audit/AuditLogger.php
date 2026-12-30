<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

/*
| Records administrative and system actions to audit_logs. Pass the acting
| user when known; system/automatic actions (auto-pause) pass null.
*/
class AuditLogger
{
    public function log(string $action, ?Model $subject = null, array $changes = [], ?User $user = null): void
    {
        AuditLog::create([
            'user_id'      => $user?->id,
            'action'       => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id'   => $subject?->getKey(),
            'changes'      => $changes ?: null,
            'ip_address'   => Request::ip(),
            'user_agent'   => substr((string) Request::userAgent(), 0, 255),
            'created_at'   => now(),
        ]);
    }
}
