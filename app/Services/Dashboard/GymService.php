<?php

namespace App\Services\Dashboard;

use App\Enums\GymStatusEnum;
use App\Enums\UserTypeEnum;
use App\Models\City;
use App\Models\Gym;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\WalletService;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class GymService
{
    use HasImage;
    public function __construct(public User $user) {}

    public function index()
    {

        return $this->user->gyms()->latest()->paginate(10);
    }



    /**
     * Create the gym owner account, his wallet and his first gym in one go.
     */
    public function store($data)
    {
        return DB::transaction(function () use ($data) {
            $gymData = $data['gym'];
            unset($data['gym']);

            $data['password'] = Hash::make($data['password']);
            $data['image'] = isset($data['image']) ? $this->saveImage($data['image'], 'user') : null;
            $data['type'] = UserTypeEnum::GYM->value;
            $data['email_verified_at'] = now();
            $data['phone_verified_at'] = now();

            $user = $this->user->create($data);
            app(WalletService::class)->walletOf($user);
            $this->storeGym($user, $gymData);

            return $user;
        });
    }

    /**
     * A gym created by the admin; approved right away unless the admin unticked "approve".
     */
    public function storeGym(User $owner, array $data): Gym
    {
        $approve = (bool) ($data['approve'] ?? false);

        foreach (['logo', 'cover'] as $file) {
            if (isset($data[$file])) {
                $data[$file] = $this->saveImage($data[$file], 'gyms');
            }
        }

        $gym = $owner->ownedGyms()->create(collect($data)->only([
            'name_ar', 'name_en', 'description_ar', 'description_en', 'phone', 'city_id', 'region_id', 'address', 'logo', 'cover',
        ])->all() + [
            'country_id'  => City::findOrFail($data['city_id'])->country_id,
            'status'      => $approve ? GymStatusEnum::APPROVED : GymStatusEnum::PENDING,
            'reviewed_by' => $approve ? auth()->id() : null,
            'reviewed_at' => $approve ? now() : null,
        ]);

        AuditLogger::log('gym_created_by_admin', $gym, [], ['owner_id' => $owner->id, 'approved' => $approve]);

        return $gym;
    }

    public function show($id)
    {
        return $this->user->findOrFail($id);
    }

    public function update($id, $data)
    {
        $user = $this->user->findOrFail($id);

        $data['password'] = $data['password'] ? Hash::make($data['password']) : $user->password;
        if (isset($data['image'])) {
            $data['image'] = $this->saveImage($data['image'], 'user');
        } else {
            $data['image'] = $user->image;
        }
        $user->update($data);

        return $user;
    }

    public function destroy($id)
    {
        $user = $this->user->findOrFail($id);

        $user->delete();

        return $user;
    }

    public function bulkDelete($ids)
    {
        return $this->user->whereIn('id', $ids)->delete();
    }
}
