<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Admin dashboard queue (docs/NOTIFICATIONS_SYSTEM.md §9): signed-in dashboard admins only
Broadcast::channel('admin', fn (User $user) => $user->type === null && $user->roles()->exists());
