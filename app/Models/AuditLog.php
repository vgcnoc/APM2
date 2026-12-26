<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'user_name', 'role', 'action', 'entity_type', 
        'entity_id', 'status_before', 'status_after', 'notes', 'ip_address'
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected static function serializeAuditValue($value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            return $encoded === false ? null : $encoded;
        }

        return (string) $value;
    }

    protected static function clampAuditString(?string $value, int $maxLength = 250): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        return mb_strlen($trimmed, 'UTF-8') > $maxLength
            ? mb_substr($trimmed, 0, $maxLength, 'UTF-8')
            : $trimmed;
    }

    public static function createLog($action, $entity, $statusBefore, $statusAfter, $notes = null)
    {
        $user = auth()->user();
        $entityType = null;
        $entityId = null;
        if (is_object($entity)) {
            $entityType = get_class($entity);
            $entityId = $entity->id ?? null;
        } elseif (is_string($entity)) {
            $entityType = $entity;
        }

        $role = $user && method_exists($user, 'getRoleNames')
            ? ($user->getRoleNames()->first() ?? $user->role)
            : ($user->role ?? null);

        self::create([
            'user_id' => $user ? $user->id : null,
            'user_name' => self::clampAuditString($user ? $user->name : 'System'),
            'role' => self::clampAuditString($role),
            'action' => self::clampAuditString((string) $action) ?? 'unknown',
            'entity_type' => self::clampAuditString($entityType),
            'entity_id' => $entityId,
            'status_before' => self::serializeAuditValue($statusBefore),
            'status_after' => self::serializeAuditValue($statusAfter),
            'notes' => $notes,
            'ip_address' => self::clampAuditString(request()?->ip(), 64),
        ]);
    }
}
