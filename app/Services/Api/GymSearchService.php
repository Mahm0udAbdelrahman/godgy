<?php

namespace App\Services\Api;

use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\PriceTier;
use Illuminate\Database\Eloquent\Builder;

/**
 * Trainee side: search gyms (governorate / area / text / equipment / price / rating / distance)
 * and open a gym page.
 */
class GymSearchService
{
    public function search(array $f, int $perPage)
    {
        $query = $this->filtered($f);

        // a WHERE on the same subquery (HAVING without GROUP BY isn't portable)
        if (isset($f['min_price'])) {
            $query->where($this->minPrice(), '>=', $f['min_price']);
        }
        if (isset($f['max_price'])) {
            $query->where($this->minPrice(), '<=', $f['max_price']);
        }

        if (isset($f['lat'], $f['lng'])) {
            $query->selectRaw(
                '(6371 * acos(least(1, cos(radians(?)) * cos(radians(lat)) * cos(radians(lng) - radians(?)) + sin(radians(?)) * sin(radians(lat))))) as distance_km',
                [$f['lat'], $f['lng'], $f['lat']]
            );
        }

        match ($f['sort'] ?? null) {
            'nearest'    => isset($f['lat'], $f['lng']) ? $query->orderByRaw('distance_km is null, distance_km') : $query->orderByDesc('rating_avg')->latest('gyms.id'),
            'rating'     => $query->orderByDesc('rating_avg'),
            'price_low'  => $query->orderByRaw('min_price is null, min_price'),
            'price_high' => $query->orderByDesc('min_price'),
            default      => $query->latest('gyms.id'),
        };

        return $query->paginate($perPage);
    }

    /**
     * The cheapest and the dearest "from" price among the gyms the other filters keep (the price
     * filter itself ignored) — the filter sheet's slider bounds.
     *
     * @return array{min_price: int, max_price: int}
     */
    public function priceRange(array $f): array
    {
        $row = \Illuminate\Support\Facades\DB::query()->fromSub($this->filtered($f)->toBase(), 't')
            ->selectRaw('min(min_price) as lo, max(min_price) as hi')->first();

        return ['min_price' => (int) floor((float) ($row->lo ?? 0)), 'max_price' => (int) ceil((float) ($row->hi ?? 0))];
    }

    /** Every filter but price, distance and sort; selects the gym's cheapest active visit price. */
    private function filtered(array $f): Builder
    {
        $query = Gym::visible()->with(['city', 'region', 'images', 'services' => fn ($q) => $q->available()->with('priceTiers')]);

        $query->when($f['governorate_id'] ?? null, fn ($q, $v) => $q->where('city_id', $v))
            ->when($f['area_id'] ?? null, fn ($q, $v) => $q->where('region_id', $v))
            ->when(trim((string) ($f['q'] ?? '')), fn ($q, $v) => $q->where(fn ($s) => $s->where('name_ar', 'like', "%{$v}%")->orWhere('name_en', 'like', "%{$v}%")
                ->orWhere('address', 'like', "%{$v}%")
                ->orWhereHas('region', fn ($r) => $r->where('name_ar', 'like', "%{$v}%")->orWhere('name_en', 'like', "%{$v}%"))))
            ->when($f['min_rating'] ?? null, fn ($q, $v) => $q->where('rating_avg', '>=', $v))
            ->when(! empty($f['negotiable']) && filter_var($f['negotiable'], FILTER_VALIDATE_BOOLEAN), fn ($q) => $q->where('negotiation_enabled', true)
                ->whereHas('services', fn ($s) => $s->available()->whereNotIn('kind', ['monthly', 'quarterly'])->where('negotiation_enabled', true)->whereNotNull('min_accepted_price')));

        foreach ($f['equipment'] ?? [] as $item) {
            $query->whereJsonContains('equipment', $item);
        }

        // cheapest active price of the gym, used by price filters and sorting
        $query->addSelect(['min_price' => $this->minPrice()]);
        $query->addSelect('gyms.*');

        return $query;
    }

    /** The gym's cheapest active visit price (correlated on gyms.id). */
    private function minPrice()
    {
        return PriceTier::selectRaw('min(price_tiers.price)')
            ->join('gym_services', fn ($j) => $j->on('gym_services.id', '=', 'price_tiers.priceable_id')->where('price_tiers.priceable_type', 'gym_service'))
            ->whereColumn('gym_services.gym_id', 'gyms.id')
            ->where('gym_services.is_active', true)
            ->whereNotIn('gym_services.kind', ['monthly', 'quarterly']);
    }

    /**
     * Full gym page. $preview lets the owner see a draft / pending gym exactly as trainees will.
     */
    public function show(int $id, bool $preview = false): Gym
    {
        $query = $preview ? Gym::query() : Gym::visible();

        $gym = $query->with([
            'city', 'region', 'images', 'branches' => fn ($q) => $q->where('is_active', true),
            'services' => fn ($q) => $q->available()->with(['service', 'priceTiers']),
        ])->find($id);

        if (! $gym) {
            throw BusinessException::notFound(__('Gym not found.'));
        }

        return $gym;
    }

    /**
     * Visible gyms only (used for route-bound trainee endpoints).
     */
    public function assertVisible(Gym $gym): void
    {
        if (! Gym::visible()->whereKey($gym->id)->exists()) {
            throw BusinessException::notFound(__('Gym not found.'));
        }
    }
}
