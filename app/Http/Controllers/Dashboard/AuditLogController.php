<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class AuditLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:audit_logs-index')];
    }

    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', 'like', "%$v%"))
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->latest()
            ->paginate(30);

        return view('dashboard.pages.audit_logs.index', compact('logs'));
    }
}
