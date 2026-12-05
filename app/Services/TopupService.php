<?php

namespace App\Services;

use App\Enums\TopupStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\TopupPackage;
use App\Models\TopupRequest;
use App\Models\User;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;

/**
 * Gym owner buys one of the admin packages by Vodafone Cash / InstaPay transfer;
 * the credit appears in the wallet only after the admin approves the request.
 */
class TopupService
{
    use HasImage;

    public function __construct(private WalletService $wallet, private SettingService $settings) {}

    public function packages()
    {
        return TopupPackage::where('is_active', true)->orderBy('sort')->get();
    }

    public function paymentDetails(): array
    {
        return [
            'vodafone_cash' => $this->settings->get('vodafone_cash_number'),
            'instapay'      => $this->settings->get('instapay_address'),
        ];
    }

    public function request(User $owner, array $data): TopupRequest
    {
        $package = TopupPackage::where('is_active', true)->find($data['package_id']);
        if (! $package) {
            throw BusinessException::field('package_id', __('Pick a package.'));
        }

        // one pending top-up per wallet
        if (TopupRequest::where('user_id', $owner->id)->where('status', TopupStatusEnum::PENDING)->exists()) {
            throw new BusinessException(__('You already have a top-up waiting for approval.'));
        }

        $topup = TopupRequest::create([
            'user_id'            => $owner->id,
            'topup_package_id'   => $package->id,
            'amount'             => $package->price,
            'credit'             => $package->credit,
            'method'             => $data['method'],
            'transfer_reference' => $data['reference'] ?? $data['transfer_reference'] ?? null,
            'sender_phone'       => $data['sender_phone'] ?? null,
            'receipt'            => isset($data['receipt']) ? $this->saveImage($data['receipt'], 'receipts') : null,
            'status'             => TopupStatusEnum::PENDING,
        ]);

        Notifier::send(User::whereNull('type')->whereHas('roles')->get(), 'topup_pending_review', [
            'owner'  => $owner->name,
            'amount' => $package->price,
        ], ['topup_request_id' => $topup->id]);

        return $topup;
    }

    public function approve(TopupRequest $topup, User $admin): TopupRequest
    {
        DB::transaction(function () use ($topup, $admin) {
            $topup = TopupRequest::whereKey($topup->id)->lockForUpdate()->first();
            $this->assertPending($topup);

            $topup->update(['status' => TopupStatusEnum::APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->wallet->credit($topup->user, (float) $topup->credit, WalletTransactionTypeEnum::TOPUP, $topup, 'Package top-up approved');

            AuditLogger::log('topup_approved', $topup, [], ['credit' => $topup->credit]);
        });

        $topup->refresh();
        Notifier::send($topup->user, 'topup_approved', ['credit' => $topup->credit], ['topup_request_id' => $topup->id]);

        return $topup;
    }

    public function reject(TopupRequest $topup, User $admin, ?string $note): TopupRequest
    {
        $this->assertPending($topup);

        $topup->update([
            'status'      => TopupStatusEnum::REJECTED,
            'admin_note'  => $note,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        AuditLogger::log('topup_rejected', $topup, [], ['note' => $note]);
        Notifier::send($topup->user, 'topup_rejected', ['note' => (string) $note], ['topup_request_id' => $topup->id]);

        return $topup;
    }

    private function assertPending(TopupRequest $topup): void
    {
        if ($topup->status !== TopupStatusEnum::PENDING) {
            throw new BusinessException(__('This request was already reviewed.'));
        }
    }
}
