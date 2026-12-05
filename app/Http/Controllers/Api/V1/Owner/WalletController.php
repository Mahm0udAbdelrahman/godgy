<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\StaffPermissionEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Http\Requests\V1\Owner\TopUpRequest as TopUpFormRequest;
use App\Http\Resources\V1\CreditPackageResource;
use App\Http\Resources\V1\LedgerEntryResource;
use App\Http\Resources\V1\TopUpResource;
use App\Models\TopupRequest;
use App\Models\User;
use App\Services\Gym\OwnerInsightsService;
use App\Services\TopupService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The owner's package (§8.8). The wallet is per owner account; staff see their owner's.
 */
class WalletController extends OwnerController
{
    private const TOP_UP = StaffPermissionEnum::TOP_UP_PACKAGE->value;

    public function __construct(private WalletService $wallets, private TopupService $topups) {}

    public function show(Request $request, OwnerInsightsService $insights)
    {
        return $this->data($insights->wallet($this->owner($request)));
    }

    public function packages()
    {
        return $this->data(CreditPackageResource::collection($this->topups->packages())->resolve());
    }

    public function topups(Request $request)
    {
        $topups = TopupRequest::with('package')->where('user_id', $this->owner($request, self::TOP_UP)->id)->latest()->get();

        return $this->data(TopUpResource::collection($topups)->resolve());
    }

    public function storeTopup(TopUpFormRequest $request)
    {
        $owner = $this->owner($request, self::TOP_UP);
        $topup = $this->topups->request($owner, $request->validated() + ['receipt' => $request->file('receipt')]);

        return $this->data(new TopUpResource($topup->load('package')), __('Request sent — your balance updates once the admin confirms the transfer.'), 201);
    }

    public function ledger(Request $request)
    {
        $type = $this->ledgerType($request);
        $entries = $this->wallets->walletOf($this->owner($request, self::TOP_UP))->transactions()
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            ->latest('id')
            ->paginate($this->perPage());

        return $this->paginated($entries, LedgerEntryResource::class);
    }

    public function export(Request $request, OwnerInsightsService $insights)
    {
        [$url, $count] = $insights->exportLedger($this->owner($request, self::TOP_UP), $this->ledgerType($request));

        return $this->data(['url' => $url], __('Your CSV of :count movements is ready.', ['count' => $count]));
    }

    private function ledgerType(Request $request): ?string
    {
        $request->validate(['type' => ['nullable', Rule::in(WalletTransactionTypeEnum::values())]]);

        return $request->query('type') ?: null;
    }

    /**
     * The wallet's owner: the caller, or the owner of the gym a staff member works at (with the permission).
     */
    private function owner(Request $request, ?string $permission = null): User
    {
        $user = $request->user();
        if ($user->isGymOwner()) {
            return $user;
        }

        $membership = $user->staffMemberships->where('is_active', true)
            ->first(fn ($m) => $permission === null || $m->hasPermission($permission));
        if (! $membership) {
            throw BusinessException::forbidden(__("You don't have permission for this."));
        }

        return $membership->gym->owner;
    }
}
