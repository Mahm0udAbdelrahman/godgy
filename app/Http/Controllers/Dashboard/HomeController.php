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
use App\Services\AuditLogger;
use App\Services\SettingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Spatie\Permission\Models\Role;

class HomeController extends Controller
{
    /**
     * Models that may be deleted through the generic confirm-delete route,
     * mapped to the permission required to delete them.
     */
    private const DELETABLE = [
        'user' => [User::class, 'users-delete'],
        'role' => [Role::class, 'roles-delete'],
    ];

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

    public function confirmDelete($model, $id)
    {
        abort_unless(isset(self::DELETABLE[$model]), 404);
        [$class, $permission] = self::DELETABLE[$model];
        abort_unless(auth()->user()->can($permission), 403);

        $data = $class::findOrFail($id);

        if ($model === 'role') {
            $data->revokePermissionTo($data->permissions);
        }

        if ($model === 'user') {
            abort_if($data->id === auth()->id(), 422, __('You cannot delete your own account'));
            DB::table('model_has_roles')->where('model_id', $id)->delete();
        }

        AuditLogger::log('deleted', $data);
        $data->delete();
        Session::flash('message', ['type' => 'success', 'text' => __('Deleted successfully')]);

        return redirect()->back();
    }
}
