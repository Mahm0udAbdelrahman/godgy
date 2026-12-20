<?php

namespace App\Services;

use App\Enums\BookingStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\CheckIn;
use App\Models\Gym;
use App\Models\Rating;
use App\Models\User;

/**
 * Mutual rating after a visit: the trainee reviews the gym (on a completed booking),
 * the gym rates the trainee. Ratings of trainees are visible only to gyms and the admin.
 */
class RatingService
{
    public function reviewBooking(User $trainee, Booking $booking, array $data): Rating
    {
        if ($booking->trainee_id !== $trainee->id) {
            throw BusinessException::notFound(__('Booking not found.'));
        }
        if ($booking->status !== BookingStatusEnum::COMPLETED) {
            throw new BusinessException(__('You can rate a visit after it is completed.'));
        }
        if ($booking->review()->exists()) {
            throw new BusinessException(__('You already rated this visit.'));
        }

        $checkIn = CheckIn::where('booking_id', $booking->id)->first() ?? CheckIn::create([
            'gym_id'     => $booking->gym_id,
            'branch_id'  => $booking->branch_id,
            'trainee_id' => $booking->trainee_id,
            'booking_id' => $booking->id,
            'method'     => 'code',
        ]);

        $rating = Rating::create([
            'check_in_id' => $checkIn->id,
            'booking_id'  => $booking->id,
            'gym_id'      => $booking->gym_id,
            'trainee_id'  => $trainee->id,
            'rater_id'    => $trainee->id,
            'target'      => 'gym',
            'stars'       => $data['stars'],
            'tags'        => array_values(array_intersect($data['tags'] ?? [], \App\Enums\ReviewTagEnum::values())),
            'comment'     => self::comment($data['comment'] ?? null),
        ]);

        $this->refreshGymAverage($booking->gym);

        $stars  = (int) $data['stars'];
        $params = [
            'stars'   => str_repeat('★', $stars) . str_repeat('☆', 5 - $stars),
            'trainee' => $trainee->name,
            'gym'     => Notifier::name($booking->gym),
            'comment' => trim((string) ($data['comment'] ?? '')) === '' ? '' : ' — "' . trim($data['comment']) . '"',
            'average' => number_format((float) $booking->gym->fresh()->rating_avg, 1),
        ];
        Notifier::gym($booking->gym, 'review_received', $params,
            ['subject' => $rating, 'prio' => $stars <= 2 ? 'normal' : 'low', 'data' => ['booking_id' => $booking->id]]);
        if ($stars === 1) {
            Notifier::admins('review_low', $params, ['subject' => $rating, 'route_params' => [$booking->gym_id], 'data' => ['gym_id' => $booking->gym_id]]);
        }

        return $rating;
    }

    public function rateTrainee(User $staff, Gym $gym, CheckIn $checkIn, array $data): Rating
    {
        if ($checkIn->gym_id !== $gym->id) {
            throw BusinessException::forbidden();
        }
        if (Rating::where('check_in_id', $checkIn->id)->where('target', 'trainee')->exists()) {
            throw new BusinessException(__('This visit was already rated.'));
        }

        return Rating::create([
            'check_in_id' => $checkIn->id,
            'booking_id'  => $checkIn->booking_id,
            'gym_id'      => $checkIn->gym_id,
            'trainee_id'  => $checkIn->trainee_id,
            'rater_id'    => $staff->id,
            'target'      => 'trainee',
            'stars'       => $data['stars'],
            'tags'        => $data['tags'] ?? [],
            'comment'     => self::comment($data['comment'] ?? null),
        ]);
    }

    public function traineeSummary(User $trainee): array
    {
        $ratings = Rating::where('trainee_id', $trainee->id)->where('target', 'trainee');

        return [
            'average' => round((float) $ratings->avg('stars'), 2),
            'count'   => $ratings->count(),
        ];
    }

    private function refreshGymAverage(Gym $gym): void
    {
        $ratings = Rating::where('gym_id', $gym->id)->where('target', 'gym');
        $gym->update([
            'rating_avg'   => round((float) $ratings->avg('stars'), 2),
            'rating_count' => $ratings->count(),
        ]);
    }

    /** Stars are the only required part: a blank comment is stored as null, never as an empty bubble. */
    public static function comment(?string $comment): ?string
    {
        $comment = trim((string) $comment);

        return $comment === '' ? null : $comment;
    }
}
