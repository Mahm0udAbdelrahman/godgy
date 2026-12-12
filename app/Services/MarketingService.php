<?php

namespace App\Services;

use App\Enums\MarketingAdStatusEnum;
use App\Enums\MarketingPaymentMethodEnum;
use App\Enums\PlatformTransactionTypeEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\MarketingAd;
use App\Models\PlatformTransaction;
use App\Models\User;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;

/**
 * Marketing ads for trainees and gym owners, free or paid (admin switch).
 * Owners pay from their package balance; trainees pay by manual transfer.
 * Always published only after admin confirmation.
 */
class MarketingService
{
    use HasImage;

    public function __construct(private SettingService $settings, private WalletService $wallet) {}

    /**
     * Approved ads for everyone; with $mine the author's own ads in any status.
     */
    public function list(User $viewer, array $filters, int $perPage)
    {
        $mine = filter_var($filters['mine'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return MarketingAd::with(['user.region', 'user.ownedGyms.region', 'user.staffMemberships.gym.region'])
            ->when($mine && ! $viewer->isTrainee(), fn ($q) => $q->where('user_id', $viewer->id), fn ($q) => $q->published())
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Owner / staff posts an ad (pending until the admin approves it) that runs 1–3 days.
     * Fee = marketing_ad_day_rates[days] × days (else the flat marketing fee). `package` debits it
     * from the owner's package now (402 if it can't cover it); `manual_transfer` debits nothing —
     * the admin checks the transfer reference / receipt.
     */
    public function create(User $user, array $data): MarketingAd
    {
        $days   = (int) ($data['duration_days'] ?? 1);
        [$dayPrice, $fee] = $this->settings->marketingAdFee($days);
        $payer  = $user->walletOwner() ?? $user;
        $method = match (true) {
            $fee <= 0                                  => MarketingPaymentMethodEnum::FREE,
            $data['payment_method'] === 'package'      => MarketingPaymentMethodEnum::PACKAGE,
            default                                    => MarketingPaymentMethodEnum::MANUAL_TRANSFER,
        };

        if ($method === MarketingPaymentMethodEnum::PACKAGE && ! $this->wallet->hasEnough($payer, $fee)) {
            throw BusinessException::insufficientBalance(__("Your package balance can't cover the EGP :fee posting fee. Top up first.", ['fee' => (int) round($fee)]));
        }

        return DB::transaction(function () use ($user, $payer, $data, $fee, $method, $days, $dayPrice) {
            $images = array_map(fn ($image) => $this->saveImage($image, 'marketing'), $data['images'] ?? []);

            $ad = MarketingAd::create([
                'user_id'            => $user->id,
                'seller_name'        => trim((string) ($data['seller_name'] ?? '')) ?: null,
                'title'              => trim($data['title']),
                'description'        => $data['description'] ?? null,
                'price'              => $data['price'] ?? 0,
                'category'           => $data['category'] ?? 'other',
                'image'              => $images[0] ?? null,
                'images'             => $images,
                'contact_phone'      => $data['phone'] ?? $user->phone,
                'duration_days'      => $days,
                'fee'                => $fee,
                'day_price'          => $dayPrice,
                'payment_method'     => $method,
                'transfer_reference' => $data['transfer_reference'] ?? null,
                'receipt'            => isset($data['receipt']) ? $this->saveImage($data['receipt'], 'receipts') : null,
                'status'             => MarketingAdStatusEnum::PENDING,
            ]);

            if ($method === MarketingPaymentMethodEnum::PACKAGE) {
                $this->wallet->debit($payer, $fee, WalletTransactionTypeEnum::MARKETING_FEE, $ad, __('Marketing ad fee'));
                $this->recordRevenue($ad);
            }

            $transfer = $method === MarketingPaymentMethodEnum::MANUAL_TRANSFER;
            Notifier::admins($transfer ? 'ad_submitted_transfer' : 'ad_submitted', [
                'title'     => $ad->title,
                'author'    => self::authorName($user),
                'days'      => $days,
                'fee'       => (int) round((float) $fee),
                'reference' => (string) ($ad->transfer_reference ?: '—'),
            ], ['subject' => $ad, 'route_params' => [], 'data' => ['ad_id' => $ad->id, 'amount' => (int) round((float) $fee)]]);

            return $ad;
        });
    }

    public function delete(User $user, MarketingAd $ad): void
    {
        if ($ad->user_id !== $user->id) {
            throw BusinessException::forbidden(__('You can only delete your own ads.'));
        }

        $ad->delete();
    }

    /**
     * Admin confirms publishing.
     */
    public function publish(MarketingAd $ad): MarketingAd
    {
        if ($ad->status !== MarketingAdStatusEnum::PENDING) {
            throw new BusinessException(__('This ad was already reviewed.'));
        }

        DB::transaction(function () use ($ad) {
            $ad->update([
                'status'       => MarketingAdStatusEnum::PUBLISHED,
                'published_at' => now(),
                'expires_at'   => now()->addDays($ad->duration_days),
            ]);

            if ($ad->fee > 0 && $ad->payment_method === MarketingPaymentMethodEnum::MANUAL_TRANSFER) {
                $this->recordRevenue($ad);
            }

            AuditLogger::log('marketing_ad_published', $ad);
        });

        Notifier::users($ad->user, 'ad_live', [
            'title' => $ad->title,
            'days'  => (int) $ad->duration_days,
            'until' => Notifier::date($ad->expires_at),
        ], self::authorOptions($ad));
        Notifier::handled('ad_submitted', $ad);

        return $ad;
    }

    /**
     * Admin rejects; a fee paid from the package balance is returned.
     */
    public function reject(MarketingAd $ad, ?string $note): MarketingAd
    {
        if ($ad->status !== MarketingAdStatusEnum::PENDING) {
            throw new BusinessException(__('This ad was already reviewed.'));
        }

        DB::transaction(function () use ($ad, $note) {
            $ad->update(['status' => MarketingAdStatusEnum::REJECTED, 'admin_note' => $note]);

            if ($ad->payment_method === MarketingPaymentMethodEnum::PACKAGE && $ad->fee > 0) {
                $this->wallet->credit($ad->user->walletOwner() ?? $ad->user, (float) $ad->fee, WalletTransactionTypeEnum::REFUND, $ad, 'Marketing ad rejected, fee returned');
                PlatformTransaction::where('reference_type', $ad->getMorphClass())->where('reference_id', $ad->id)->delete();
            }

            AuditLogger::log('marketing_ad_rejected', $ad, [], ['note' => $note]);
        });

        $refunded = $ad->payment_method === MarketingPaymentMethodEnum::PACKAGE && $ad->fee > 0;
        Notifier::users($ad->user, $refunded ? 'ad_rejected_refunded' : 'ad_rejected', [
            'title'  => $ad->title,
            'reason' => Notifier::reason($note),
            'fee'    => (int) round((float) $ad->fee),
        ], self::authorOptions($ad));
        Notifier::handled('ad_submitted', $ad);

        return $ad;
    }

    /**
     * Ads by a trainee open the trainee marketing board; ads by an owner / staff open "my ads".
     */
    public static function authorOptions(MarketingAd $ad): array
    {
        return [
            'subject' => $ad,
            'link'    => $ad->user?->isTrainee() ? '/trainee/marketing' : '/owner/marketing',
            'data'    => ['ad_id' => $ad->id],
        ];
    }

    private static function authorName(User $user): array|string
    {
        $gym = $user->isTrainee() ? null : $user->walletOwner()?->ownedGyms()->first();

        return $gym ? Notifier::name($gym) : (string) $user->name;
    }

    private function recordRevenue(MarketingAd $ad): void
    {
        PlatformTransaction::create([
            'type'           => PlatformTransactionTypeEnum::MARKETING_FEE,
            'amount'         => $ad->fee,
            'user_id'        => $ad->user_id,
            'reference_type' => $ad->getMorphClass(),
            'reference_id'   => $ad->id,
            'description'    => 'Marketing ad fee',
        ]);
    }
}
