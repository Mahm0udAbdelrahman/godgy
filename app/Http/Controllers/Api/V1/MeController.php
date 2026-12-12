<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\DeviceTokenRequest;
use App\Http\Requests\V1\Auth\ProfileRequest;
use App\Http\Resources\V1\GymResource;
use App\Http\Resources\V1\ReviewResource;
use App\Http\Resources\V1\UserResource;
use App\Models\DeviceToken;
use App\Models\Gym;
use App\Models\Rating;
use App\Services\Api\AccountService;
use App\Traits\ApiV1Response;
use App\Traits\HasImage;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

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

    /**
     * Saves this phone's FCM token (upsert by token: a phone that changed account moves to it),
     * in the language of Accept-Language, tied to the current session.
     */
    public function deviceToken(DeviceTokenRequest $request)
    {
        $session = $request->user()->currentAccessToken();

        DeviceToken::register($request->user(), $request->fcm_token, $request->platform, app()->getLocale(),
            $session instanceof PersonalAccessToken ? $session->id : null);

        return $this->message(__('Saved.'));
    }

    /**
     * Sign-out: the next account on this phone must not get this account's pushes.
     */
    public function forgetDeviceToken(Request $request)
    {
        $request->validate(['fcm_token' => ['required', 'string', 'max:500']]);

        $request->user()->deviceTokens()->where('token_hash', DeviceToken::hashOf($request->fcm_token))->delete();

        return $this->message(__('Removed.'));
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
