<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin dashboard work queue: one item per fact for the whole admin team. It leaves the
 * Open tab by itself when the underlying item is resolved (handled_at), or when an admin
 * marks it handled.
 */
class AdminNotification extends Model
{
    protected $fillable = [
        'type', 'priority', 'title_ar', 'title_en', 'body_ar', 'body_en', 'data', 'subject_type', 'subject_id',
        'dedupe_key', 'route', 'route_params', 'read_by', 'handled_by', 'handled_at', 'due_at', 'escalated_at',
    ];

    protected $casts = [
        'data'         => 'array',
        'route_params' => 'array',
        'read_by'      => 'array',
        'handled_at'   => 'datetime',
        'due_at'       => 'datetime',
        'escalated_at' => 'datetime',
    ];

    public function subject()
    {
        return $this->morphTo();
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('handled_at');
    }

    public function scopeUnreadBy(Builder $query, User $admin): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('read_by')->orWhereJsonDoesntContain('read_by', $admin->id));
    }

    public function isReadBy(User $admin): bool
    {
        return in_array($admin->id, $this->read_by ?? [], true);
    }

    public function markReadBy(User $admin): void
    {
        if (! $this->isReadBy($admin)) {
            $this->update(['read_by' => array_values(array_merge($this->read_by ?? [], [$admin->id]))]);
        }
    }

    public function title(?string $lang = null): string
    {
        return ($lang ?? app()->getLocale()) === 'en' ? $this->title_en : $this->title_ar;
    }

    public function body(?string $lang = null): string
    {
        return ($lang ?? app()->getLocale()) === 'en' ? $this->body_en : $this->body_ar;
    }

    /**
     * The dashboard page of the item (null when the route is gone).
     */
    public function link(): ?string
    {
        try {
            return $this->route ? route($this->route, $this->route_params ?? []) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Resource sent to the dashboard (list, broadcast).
     */
    public function toDashboardArray(?User $admin = null): array
    {
        return [
            'id'         => $this->id,
            'type'       => $this->type,
            'priority'   => $this->priority,
            'title'      => $this->title(),
            'body'       => $this->body(),
            'link'       => $this->link(),
            'data'       => $this->data ?? (object) [],
            'is_read'    => $admin ? $this->isReadBy($admin) : false,
            'handled_at' => $this->handled_at?->toIso8601ZuluString(),
            'handled_by' => $this->handled_by,
            'due_at'     => $this->due_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
