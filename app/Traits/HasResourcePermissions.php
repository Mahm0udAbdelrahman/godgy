<?php

namespace App\Traits;

use Illuminate\Routing\Controllers\Middleware;

/**
 * Enforces Spatie permissions ("{prefix}-index", "{prefix}-create", ...) on a
 * dashboard resource controller, so hiding buttons in Blade is not the only guard.
 *
 * Controllers using it must implement HasMiddleware and define PERMISSION_PREFIX.
 */
trait HasResourcePermissions
{
    public static function middleware(): array
    {
        $p = static::PERMISSION_PREFIX;

        return [
            new Middleware("permission:{$p}-index", only: ['index']),
            new Middleware("permission:{$p}-show", only: ['show']),
            new Middleware("permission:{$p}-create", only: ['create', 'store']),
            new Middleware("permission:{$p}-update", only: ['edit', 'update', 'approve', 'reject', 'toggle', 'reply', 'publish']),
            new Middleware("permission:{$p}-delete", only: ['destroy', 'bulkDelete']),
        ];
    }
}
