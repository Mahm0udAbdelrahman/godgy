<?php

namespace App\Services;

use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Models\Gym;
use App\Models\GymRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The owner / staff "requests" queue. Rows are opened by trainee actions and
 * closed when the gym confirms or rejects them (from the queue or the reception desk).
 */
class GymRequestService
{
    public function open(GymRequestTypeEnum $type, Gym $gym, User $trainee, Model $requestable, ?float $amount, string $details, ?int $branchId = null): GymRequest
    {
        return GymRequest::firstOrCreate(
            [
                'requestable_type' => $requestable->getMorphClass(),
                'requestable_id'   => $requestable->getKey(),
                'type'             => $type,
                'status'           => GymRequestStatusEnum::PENDING,
            ],
            [
                'gym_id'     => $gym->id,
                'branch_id'  => $branchId,
                'trainee_id' => $trainee->id,
                'amount'     => $amount,
                'details'    => $details,
            ]
        );
    }

    /**
     * Close the pending request of an item that was handled elsewhere.
     */
    public function close(Model $requestable, GymRequestStatusEnum $status, ?User $by = null, ?string $reason = null): void
    {
        GymRequest::where('requestable_type', $requestable->getMorphClass())
            ->where('requestable_id', $requestable->getKey())
            ->pending()
            ->update([
                'status'        => $status,
                'handled_by'    => $by?->id,
                'handled_at'    => now(),
                'reject_reason' => $reason,
            ]);
    }
}
