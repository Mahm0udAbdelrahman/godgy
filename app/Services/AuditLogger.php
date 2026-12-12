<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the audit trail for sensitive operations (approvals, money, settings, deletions).
 */
class AuditLogger
{
    public static function log(string $action, ?Model $model = null, array $old = [], array $new = []): AuditLog
    {
        $request = request();

        return AuditLog::create([
            'user_id'        => auth()->id(),
            'action'         => $action,
            'auditable_type' => $model?->getMorphClass(),
            'auditable_id'   => $model?->getKey(),
            'old_values'     => $old ?: null,
            'new_values'     => $new ?: null,
            'ip_address'     => $request?->ip(),
            'user_agent'     => substr((string) $request?->userAgent(), 0, 255),
        ]);
    }
}
