<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\GymStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * Admin review of gyms: a gym is visible to trainees only after approval.
 */
class GymReviewController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'gym_requests';

    /**
     * Gym approvals (GODGY admin template · A2): status tabs, queue on the start
     * side and the selected gym's details beside it (?gym={id}).
     */
    public function index(Request $request)
    {
        // The topbar search looks through every status unless a tab is picked
        $status = $request->query('status', $request->filled('search') ? null : GymStatusEnum::PENDING->value);
        abort_unless($status === null || in_array($status, GymStatusEnum::values(), true), 404);

        $counts = Gym::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $gyms = Gym::with(['owner', 'city', 'region'])
            ->when($status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('search'), fn ($q, $v) => $q->where(fn ($s) => $s->where('name_ar', 'like', "%$v%")->orWhere('name_en', 'like', "%$v%")))
            ->latest()
            ->paginate(15);

        $gym = $request->query('gym') ? Gym::find($request->query('gym')) : $gyms->first();
        $gym?->load(['owner.wallet', 'city', 'region', 'images', 'equipmentItems', 'services.service', 'services.priceTiers', 'plans.priceTiers']);

        return view('dashboard.pages.gym_requests.index', compact('gyms', 'gym', 'status', 'counts'));
    }

    public function show(Gym $gym)
    {
        $gym->load(['owner.wallet', 'city', 'region', 'country', 'images', 'equipmentItems', 'branches', 'services.service', 'services.priceTiers', 'plans.priceTiers', 'staff.user']);

        return view('dashboard.pages.gym_requests.show', compact('gym'));
    }

    public function approve(Gym $gym)
    {
        $old = $gym->status->value;
        $gym->update(['status' => GymStatusEnum::APPROVED, 'rejection_reason' => null, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);

        AuditLogger::log('gym_approved', $gym, ['status' => $old], ['status' => 'approved']);
        Notifier::gym($gym, 'gym_approved', ['gym' => Notifier::name($gym)], ['subject' => $gym, 'suffix' => (string) $gym->reviewed_at?->timestamp]);
        Notifier::handled(['gym_submitted', 'gym_resubmitted'], $gym);
        return $this->done(__('Gym approved and published.'));
    }

    public function reject(Request $request, Gym $gym)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $old  = $gym->status->value;
        $gym->update(['status' => GymStatusEnum::REJECTED, 'rejection_reason' => $data['reason'], 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);

        AuditLogger::log('gym_rejected', $gym, ['status' => $old], ['status' => 'rejected', 'reason' => $data['reason']]);
        Notifier::gym($gym, 'gym_rejected', ['gym' => Notifier::name($gym), 'reason' => $data['reason']],
            ['subject' => $gym, 'suffix' => (string) $gym->reviewed_at?->timestamp]);
        Notifier::handled(['gym_submitted', 'gym_resubmitted'], $gym);
        return $this->done(__('Gym rejected. The owner has been notified.'));
    }

    /**
     * Suspend / re-activate an approved gym.
     */
    public function toggle(Gym $gym)
    {
        $new = $gym->status === GymStatusEnum::SUSPENDED ? GymStatusEnum::APPROVED : GymStatusEnum::SUSPENDED;
        $old = $gym->status->value;
        $gym->update(['status' => $new]);

        AuditLogger::log('gym_status_changed', $gym, ['status' => $old], ['status' => $new->value]);
        if ($new === GymStatusEnum::SUSPENDED) {
            Notifier::gym($gym, 'gym_suspended', ['gym' => Notifier::name($gym)], ['subject' => $gym, 'suffix' => (string) now()->timestamp]);
        }
        return $this->done($new === GymStatusEnum::SUSPENDED ? __('Gym suspended.') : __('Gym re-activated.'));
    }
}
