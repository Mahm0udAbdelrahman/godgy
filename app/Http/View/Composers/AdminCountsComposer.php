<?php

namespace App\Http\View\Composers;

use App\Enums\GymStatusEnum;
use App\Enums\MarketingAdStatusEnum;
use App\Enums\TicketStatusEnum;
use App\Enums\TopupStatusEnum;
use App\Models\Gym;
use App\Models\GymOffer;
use App\Models\MarketingAd;
use App\Models\SupportTicket;
use App\Models\TopupRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Feeds the sidebar badges on every dashboard page (GODGY admin template).
 * Registered in AppServiceProvider::boot() for 'dashboard.layouts.*'.
 */
class AdminCountsComposer
{
    public function compose(View $view): void
    {
        $view->with('adminCounts', $this->counts());
    }

    /** Also used by HomeController for the four queue cards. */
    public function counts(): array
    {
        return Cache::remember('admin.counts', 30, fn () => [
            'gyms_pending'   => Gym::where('status', GymStatusEnum::PENDING)->count(),
            'topups_pending' => TopupRequest::where('status', TopupStatusEnum::PENDING)->count(),
            // ads + transfer-paid offer batches: both are reviewed on the Marketing page
            'ads_pending'    => MarketingAd::where('status', MarketingAdStatusEnum::PENDING)->count()
                + GymOffer::where('status', GymOffer::PENDING)->distinct()->count('batch'),
            'tickets_open'   => SupportTicket::where('status', TicketStatusEnum::OPEN)->count(),
        ]);
    }
}
