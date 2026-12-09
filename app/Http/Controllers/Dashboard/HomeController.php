<?php
namespace App\Http\Controllers\Dashboard;

use App\Enums\GymStatusEnum;
use App\Enums\PlatformTransactionTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\View\Composers\AdminCountsComposer;
use App\Models\Gym;
use App\Models\PlatformTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\SettingService;

class HomeController extends Controller
{
    /**
     * Overview page (GODGY admin template · A1).
     */
    public function index(SettingService $settings)
    {
        $weekAgo = now()->subWeek();
        $commission = fn () => PlatformTransaction::where('type', PlatformTransactionTypeEnum::COMMISSION);

        $opsToday = $commission()->whereDate('created_at', today())->count();
        $opsYesterday = $commission()->whereDate('created_at', today()->subDay())->count();
        $commissionToday = (float) $commission()->whereDate('created_at', today())->sum('amount');
        $commissionYesterday = (float) $commission()->whereDate('created_at', today()->subDay())->sum('amount');
        $pct = fn (float $now, float $before) => $before > 0 ? (int) round(($now - $before) / $before * 100) : ($now > 0 ? 100 : 0);

        $kpis = [
            'approved_gyms' => [
                'value'      => Gym::where('status', GymStatusEnum::APPROVED)->count(),
                'delta_week' => Gym::where('status', GymStatusEnum::APPROVED)->where('reviewed_at', '>=', $weekAgo)->count(),
            ],
            'trainees' => [
                'value'      => User::query()->trainees()->count(),
                'delta_week' => User::query()->trainees()->where('created_at', '>=', $weekAgo)->count(),
            ],
            'confirmed_ops_today' => ['value' => $opsToday, 'delta_pct' => $pct($opsToday, $opsYesterday)],
            'commission_today'    => ['amount' => $commissionToday, 'delta_pct' => $pct($commissionToday, $commissionYesterday)],
        ];

        $latestOperations = PlatformTransaction::with('gym')->latest()->take(7)->get();

        $byDay = $commission()->where('created_at', '>=', today()->subDays(6))
            ->selectRaw('DATE(created_at) as day, SUM(amount) as total')
            ->groupBy('day')->pluck('total', 'day');
        $commissionWeek = collect(range(6, 0))->map(fn ($d) => [
            'day'    => today()->subDays($d)->translatedFormat('D'),
            'amount' => (float) ($byDay[today()->subDays($d)->toDateString()] ?? 0),
        ])->all();

        $lowBalanceGyms = Wallet::with('user')
            ->whereHas('user', fn ($q) => $q->gyms())
            ->where('balance', '<=', (float) $settings->get('low_balance_threshold'))
            ->orderBy('balance')->take(5)->get();

        return view('dashboard.pages.home', [
            'kpis'             => $kpis,
            'queues'           => app(AdminCountsComposer::class)->counts(),
            'latestOperations' => $latestOperations,
            'commissionWeek'   => $commissionWeek,
            'lowBalanceGyms'   => $lowBalanceGyms,
            'platformIncome'   => (float) PlatformTransaction::sum('amount'),
            'gymOwners'        => User::query()->gyms()->count(),
        ]);
    }
}
