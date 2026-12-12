<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Enums\PlatformTransactionTypeEnum;
use App\Enums\TopupStatusEnum;
use App\Models\PlatformTransaction;
use App\Models\TopupRequest;
use App\Models\Wallet;
use App\Services\SettingService;
use App\Services\TopupService;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * Admin approves gym owners' package top-up requests (Vodafone Cash / InstaPay transfers).
 */
class TopupController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'topups';

    public function __construct(private TopupService $topups) {}

    /**
     * Finance & top-ups (GODGY admin template · A3): summary, top-up requests by
     * status, platform revenue this month and the lowest owner balances.
     */
    public function index(Request $request, SettingService $settings)
    {
        $status = $request->query('status', TopupStatusEnum::PENDING->value);
        abort_unless(in_array($status, TopupStatusEnum::values(), true), 404);

        $topups = TopupRequest::with(['user', 'package', 'reviewer'])
            ->where('status', $status)
            ->latest()
            ->paginate(15);

        $pending = TopupRequest::where('status', TopupStatusEnum::PENDING);
        $monthStart = now()->startOfMonth();
        $summary = [
            'pending_count'    => (clone $pending)->count(),
            'pending_amount'   => (float) (clone $pending)->sum('amount'),
            'approved_month'   => (float) TopupRequest::where('status', TopupStatusEnum::APPROVED)->where('reviewed_at', '>=', $monthStart)->sum('credit'),
            'commission_month' => (float) PlatformTransaction::where('created_at', '>=', $monthStart)->sum('amount'),
        ];
        $counts = TopupRequest::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $byType = PlatformTransaction::where('created_at', '>=', $monthStart)
            ->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');
        $max = max(1, (float) $byType->max());
        $revenueByType = collect(PlatformTransactionTypeEnum::cases())->map(fn ($t) => [
            'name'   => $t->label(),
            'amount' => (float) ($byType[$t->value] ?? 0),
            'share'  => (int) round((float) ($byType[$t->value] ?? 0) / $max * 100),
        ])->sortByDesc('amount')->values();

        $threshold = (float) $settings->get('low_balance_threshold');
        $balances = Wallet::with('user')->whereHas('user', fn ($q) => $q->gyms())->orderBy('balance')->take(8)->get();

        return view('dashboard.pages.topups.index', compact('topups', 'status', 'counts', 'summary', 'revenueByType', 'balances', 'threshold'));
    }

    public function approve(TopupRequest $topup)
    {
        $this->topups->approve($topup, auth()->user());

        return $this->done(__('Top-up approved. The balance is updated.'));
    }

    public function reject(Request $request, TopupRequest $topup)
    {
        $data = $request->validate(['note' => 'nullable|string|max:255']);
        $this->topups->reject($topup, auth()->user(), $data['note'] ?? null);

        return $this->done(__('Top-up rejected. The owner has been notified.'));
    }
}
