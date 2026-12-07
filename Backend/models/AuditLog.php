<?php

use Illuminate\Database\Eloquent\Builder; // @intelephense-ignore-line
use Illuminate\Database\Eloquent\Model; // @intelephense-ignore-line

/**
 * Audit trail for user actions and changes to application records.
 *
 * The audit_logs table should include user_id, action, auditable_type,
 * auditable_id, old_values, new_values, ip_address, and user_agent columns.
 */
class AuditLog extends Model // @intelephense-ignore-line
{
	protected $table = 'audit_logs';

	protected $fillable = [
		'user_id', 'action', 'auditable_type', 'auditable_id',
		'old_values', 'new_values', 'ip_address', 'user_agent',
	];

	protected $casts = [
		'old_values' => 'array',
		'new_values' => 'array',
	];

	/** Log an action such as login, export, or permission change. */
	public static function logAction(
		?int $userId,
		string $action,
		array $details = [],
		?string $ipAddress = null,
		?string $userAgent = null
	): self {
		return static::create([ // @intelephense-ignore-line
			'user_id' => $userId,
			'action' => $action,
			'new_values' => $details ?: null,
			'ip_address' => $ipAddress,
			'user_agent' => $userAgent,
		]);
	}

	/** Store before-and-after values for a changed model. */
	public static function recordChange(
		?int $userId,
		Model $record, // @intelephense-ignore-line
		array $oldValues,
		array $newValues,
		string $action = 'updated',
		?string $ipAddress = null,
		?string $userAgent = null
	): self {
		return static::create([ // @intelephense-ignore-line
			'user_id' => $userId,
			'action' => $action,
			'auditable_type' => $record->getMorphClass(),
			'auditable_id' => $record->getKey(),
			'old_values' => $oldValues,
			'new_values' => $newValues,
			'ip_address' => $ipAddress,
			'user_agent' => $userAgent,
		]);
	}

	/** Query the audit history for a record, newest first. */
	public static function historyFor(Model $record): Builder // @intelephense-ignore-line
	{
		return static::query() // @intelephense-ignore-line
			->where('auditable_type', $record->getMorphClass())
			->where('auditable_id', $record->getKey())
			->latest();
	}

	/** Scope audit entries to a user, newest first. */
	public function scopeForUser(Builder $query, int $userId): Builder // @intelephense-ignore-line
	{
		return $query->where('user_id', $userId)->latest();
	}
}
