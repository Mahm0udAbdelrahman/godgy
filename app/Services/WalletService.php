<?php

namespace App\Services;

use App\Enums\PlatformTransactionTypeEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\PlatformTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes a gym owner's credit balance.
 * Every change is done under a row lock and written to the wallet ledger.
 */
class WalletService
{
    public function __construct(private SettingService $settings) {}

    public function walletOf(User $owner): Wallet
    {
        return Wallet::firstOrCreate(['user_id' => $owner->id], ['balance' => 0]);
    }

    public function hasEnough(User $owner, float $amount): bool
    {
        return (float) $this->walletOf($owner)->balance >= round($amount, 2);
    }

    public function credit(User $owner, float $amount, WalletTransactionTypeEnum $type, ?Model $reference = null, ?string $description = null): WalletTransaction
    {
        return DB::transaction(function () use ($owner, $amount, $type, $reference, $description) {
            $wallet = Wallet::whereKey($this->walletOf($owner)->id)->lockForUpdate()->first();
            $wallet->balance = round((float) $wallet->balance + $amount, 2);

            // Balance is healthy again: allow a fresh low-balance alert next time
            if ($wallet->balance > $this->settings->get('low_balance_threshold')) {
                $wallet->low_balance_notified_at = null;
            }
            $wallet->save();

            return $this->record($wallet, $amount, $type, $reference, $description);
        });
    }

    /**
     * Debit the wallet. Throws 402 when the balance is not enough, unless $allowNegative:
     * commissions on cash the gym already collected are always booked (the balance may go
     * below zero; new bookings stop until the owner tops up).
     */
    public function debit(User $owner, float $amount, WalletTransactionTypeEnum $type, ?Model $reference = null, ?string $description = null, bool $allowNegative = false): WalletTransaction
    {
        $amount = round($amount, 2);

        $transaction = DB::transaction(function () use ($owner, $amount, $type, $reference, $description, $allowNegative) {
            $wallet = Wallet::whereKey($this->walletOf($owner)->id)->lockForUpdate()->first();

            if (! $allowNegative && (float) $wallet->balance < $amount) {
                throw BusinessException::insufficientBalance();
            }

            $wallet->balance = round((float) $wallet->balance - $amount, 2);
            $wallet->save();

            return $this->record($wallet, -$amount, $type, $reference, $description);
        });

        $this->alertIfLow($owner);

        return $transaction;
    }

    /**
     * Deduct the platform commission of a confirmed operation from the gym owner's
     * wallet and record it as platform revenue.
     */
    public function deductCommission(Gym $gym, float $amount, Model $reference, string $description, WalletTransactionTypeEnum $type = WalletTransactionTypeEnum::COMMISSION, bool $allowNegative = false): void
    {
        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($gym, $amount, $reference, $description, $type, $allowNegative) {
            $this->debit($gym->owner, $amount, $type, $reference, $description, $allowNegative);

            PlatformTransaction::create([
                'type'           => PlatformTransactionTypeEnum::tryFrom($type->value) ?? PlatformTransactionTypeEnum::COMMISSION,
                'amount'         => round($amount, 2),
                'user_id'        => $gym->owner_id,
                'gym_id'         => $gym->id,
                'reference_type' => $reference->getMorphClass(),
                'reference_id'   => $reference->getKey(),
                'description'    => $description,
            ]);
        });
    }

    /**
     * Warn the owner before the balance runs out; repeated every N hours while low.
     */
    public function alertIfLow(User $owner): void
    {
        $wallet    = $this->walletOf($owner)->fresh();
        $threshold = (float) $this->settings->get('low_balance_threshold');
        $repeat    = (int) $this->settings->get('low_balance_repeat_hours');

        if ((float) $wallet->balance > $threshold) {
            return;
        }

        if ($wallet->low_balance_notified_at && $wallet->low_balance_notified_at->gt(now()->subHours($repeat))) {
            return;
        }

        $wallet->update(['low_balance_notified_at' => now()]);
        Notifier::send($owner, 'low_balance', ['balance' => $wallet->balance]);
    }

    private function record(Wallet $wallet, float $amount, WalletTransactionTypeEnum $type, ?Model $reference, ?string $description): WalletTransaction
    {
        return $wallet->transactions()->create([
            'type'           => $type,
            'amount'         => round($amount, 2),
            'balance_after'  => $wallet->balance,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id'   => $reference?->getKey(),
            'description'    => $description,
        ]);
    }
}
