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

    /**
     * New gym owner: the welcome credit from admin settings (`owner_signup_credit`), once per owner.
     */
    public function grantSignupCredit(User $owner): void
    {
        $wallet = $this->walletOf($owner);
        $amount = (float) $this->settings->get('owner_signup_credit');
        if ($amount <= 0) {
            return;
        }

        if ($wallet->transactions()->where('type', WalletTransactionTypeEnum::SIGNUP_CREDIT->value)->exists()) {
            return;
        }

        $this->credit($owner, $amount, WalletTransactionTypeEnum::SIGNUP_CREDIT, null, 'Welcome credit');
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

        $emptied = false;

        $transaction = DB::transaction(function () use ($owner, $amount, $type, $reference, $description, $allowNegative, &$emptied) {
            $wallet = Wallet::whereKey($this->walletOf($owner)->id)->lockForUpdate()->first();

            if (! $allowNegative && (float) $wallet->balance < $amount) {
                throw BusinessException::insufficientBalance();
            }

            $before          = (float) $wallet->balance;
            $wallet->balance = round($before - $amount, 2);
            $wallet->save();
            // the stop rule: new bookings need balance >= their commission, so 0 stops them
            $emptied = $before > 0 && (float) $wallet->balance <= 0;

            return $this->record($wallet, -$amount, $type, $reference, $description);
        });

        if ($type !== WalletTransactionTypeEnum::ACCOUNT_DELETION) {
            $emptied ? $this->alertEmpty($owner) : $this->alertIfLow($owner);
        }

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

        $params = [
            'balance'   => (int) round((float) $wallet->balance),
            'threshold' => (int) round($threshold),
            'gym'       => $this->gymLabel($owner),
        ];
        $opts = ['subject' => $wallet, 'suffix' => $wallet->low_balance_notified_at->timestamp, 'data' => ['amount' => $params['balance']]];
        Notifier::wallet($owner, 'balance_low', $params, $opts);
        Notifier::admins('balance_low', $params, $opts + ['route_params' => []]);
    }

    /**
     * The balance just reached zero: trainees can't book the owner's gyms until a top-up.
     */
    public function alertEmpty(User $owner): void
    {
        $wallet = $this->walletOf($owner)->fresh();
        $wallet->update(['low_balance_notified_at' => now()]);

        $params = [
            'balance' => (int) round((float) $wallet->balance),
            'gym'     => $this->gymLabel($owner),
            'time'    => \App\Support\GymFacts::now()->format('H:i'),
        ];
        $opts = ['subject' => $wallet, 'suffix' => now()->timestamp, 'data' => ['amount' => $params['balance']]];
        Notifier::wallet($owner, 'balance_empty', $params, $opts);
        Notifier::admins('balance_empty', $params, $opts + ['route_params' => []]);
    }

    private function gymLabel(User $owner): array|string
    {
        $gyms = $owner->ownedGyms()->get(['id', 'name_ar', 'name_en']);

        return $gyms->isEmpty() ? (string) $owner->name : [
            'ar' => $gyms->map(fn ($g) => Notifier::name($g)['ar'])->implode('، '),
            'en' => $gyms->map(fn ($g) => Notifier::name($g)['en'])->implode(', '),
        ];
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
