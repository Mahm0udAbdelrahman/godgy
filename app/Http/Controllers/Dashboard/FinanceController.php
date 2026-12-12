<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\PlatformTransactionTypeEnum;
use App\Http\Controllers\Controller;
use App\Models\PlatformTransaction;
use App\Models\Wallet;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Gym owners' balances and movements, and the platform revenue (commissions, marketing, deleted balances).
 */
class FinanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:wallets-index')];
    }

    public function wallets(Request $request, SettingService $settings)
    {
        $wallets = Wallet::with('user')
            ->when($request->query('low'), fn ($q) => $q->where('balance', '<=', $settings->get('low_balance_threshold')))
            ->when($request->query('search'), fn ($q, $v) => $q->whereHas('user', fn ($u) => $u->withTrashed()->where('name', 'like', "%$v%")->orWhere('email', 'like', "%$v%")))
            ->orderBy('balance')
            ->paginate(20);

        return view('dashboard.pages.finance.wallets', compact('wallets'));
    }

    public function transactions(Wallet $wallet)
    {
        $wallet->load('user');
        $transactions = $wallet->transactions()->latest()->paginate(30);

        return view('dashboard.pages.finance.transactions', compact('wallet', 'transactions'));
    }

    public function revenue(Request $request)
    {
        $query = PlatformTransaction::with(['user', 'gym'])
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v));

        $totals = collect(PlatformTransactionTypeEnum::cases())->mapWithKeys(fn ($type) => [
            $type->value => (float) (clone $query)->where('type', $type)->sum('amount'),
        ]);
        $transactions = $query->latest()->paginate(30);

        return view('dashboard.pages.finance.revenue', compact('transactions', 'totals'));
    }
}
