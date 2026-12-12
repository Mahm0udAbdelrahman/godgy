<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\DeviceTokenRequest;
use App\Http\Requests\V1\Auth\ProfileRequest;
use App\Http\Resources\V1\GymResource;
use App\Http\Resources\V1\ReviewResource;
use App\Http\Resources\V1\UserResource;
use App\Models\Gym;
use App\Models\Rating;
use App\Services\Api\AccountService;
use App\Traits\ApiV1Response;
use App\Traits\HasImage;
use Illuminate\Http\Request;

/**
 * The signed-in account: profile, device token, account deletion, favourites and reviews.
 */
class MeController extends Controller
{
    use ApiV1Response, HasImage;

    public function __construct(private AccountService $accounts) {}

    public function show(Request $request)
    {
        return $this->data(new UserResource($request->user()->load('staffMemberships')));
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        // contract field => users column; only the fields that were sent are changed
        $columns = [
            'full_name' => 'name', 'email' => 'email', 'phone' => 'phone', 'governorate_id' => 'city_id',
            'area_id' => 'region_id', 'height_cm' => 'height', 'weight_kg' => 'weight',
        ];
        $attributes = [];
        foreach ($columns as $field => $column) {
            if (array_key_exists($field, $data)) {
                $attributes[$column] = $data[$field];
            }
        }

        if ($request->hasFile('avatar')) {
            $attributes['image'] = $this->saveImage($request->file('avatar'), 'user');
        }
        if (isset($attributes['phone']) && $attributes['phone'] !== $user->phone) {
            $attributes['phone_verified_at'] = null;
        }

        $user->update($attributes);

        return $this->data(new UserResource($user->fresh()->load('staffMemberships')), __('Profile updated.'));
    }

    public function deviceToken(DeviceTokenRequest $request)
    {
        $request->user()->update(['fcm_token' => $request->fcm_token]);

        return $this->message(__('Saved.'));
    }

    /**
     * What the user loses before confirming account deletion (subscriptions, bookings, owner balance).
     */
    public function deletionPreview(Request $request)
    {
        return $this->data($this->accounts->preview($request->user()));
    }

    public function destroy(Request $request)
    {
        $this->accounts->delete($request->user());

        return $this->message(__('Your account was deleted.'));
    }

    public function favourites(Request $request)
    {
        $ids  = $request->user()->favorites()->where('favoritable_type', 'gym')->pluck('favoritable_id');
        $gyms = Gym::visible()->with(['city', 'region', 'images', 'services' => fn ($q) => $q->available()->with('priceTiers')])
            ->whereIn('id', $ids)->paginate($this->perPage());
        $request->attributes->set('favourite_gym_ids', $ids->all());

        return $this->paginated($gyms, GymResource::class);
    }

    public function reviews(Request $request)
    {
        $reviews = Rating::with(['gym', 'booking.gymService.service', 'booking.gymOffer'])->where('trainee_id', $request->user()->id)->where('target', 'gym')
            ->latest()->paginate($this->perPage());

        return $this->paginated($reviews, ReviewResource::class);
    }
}
