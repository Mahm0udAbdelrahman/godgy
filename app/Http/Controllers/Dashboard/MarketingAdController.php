<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MarketingAd;
use App\Models\Report;
use App\Services\MarketingService;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * Marketing ads waiting for publish confirmation, and user reports on gyms / ads.
 */
class MarketingAdController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'marketing_ads';

    public function __construct(private MarketingService $marketing) {}

    public function index(Request $request)
    {
        $ads = MarketingAd::with('user')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest()
            ->paginate(20);

        $reports = Report::with(['user', 'reportable'])->where('status', 'open')->latest()->limit(50)->get();

        return view('dashboard.pages.marketing_ads.index', compact('ads', 'reports'));
    }

    public function publish(MarketingAd $marketingAd)
    {
        $this->marketing->publish($marketingAd);
        $this->flash(__('Ad published'));

        return back();
    }

    public function reject(Request $request, MarketingAd $marketingAd)
    {
        $data = $request->validate(['note' => 'nullable|string|max:255']);
        $this->marketing->reject($marketingAd, $data['note'] ?? null);
        $this->flash(__('Ad rejected'));

        return back();
    }

    public function closeReport(Report $report)
    {
        $report->update(['status' => 'closed']);

        // the queue item leaves the Open tab once no report on the ad is open
        $open = \App\Models\Report::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)
            ->where('status', '!=', 'closed')->exists();
        if (! $open && $report->reportable) {
            \App\Services\Notifier::handled('ad_reported', $report->reportable);
        }

        $this->flash(__('Saved.'));

        return back();
    }
}
