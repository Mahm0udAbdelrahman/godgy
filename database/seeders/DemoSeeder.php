<?php

namespace Database\Seeders;

use App\Enums\GymStaffRoleEnum;
use App\Enums\GymStatusEnum;
use App\Enums\UserTypeEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Models\City;
use App\Models\Gym;
use App\Models\Service;
use App\Models\User;
use App\Services\Gym\CatalogService;
use App\Services\WalletService;
use Illuminate\Database\Seeder;

/**
 * Local demo data (runs only in the local environment).
 *   owner@demo.test   / password   gym owner with 1000 EGP balance
 *   trainee@demo.test / password   trainee
 *   +201000000003                  reception staff (signs in with phone OTP)
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $base = ['password' => 'password', 'email_verified_at' => now(), 'phone_verified_at' => now()];

        $owner   = User::firstOrCreate(['email' => 'owner@demo.test'], $base + ['name' => 'Demo Owner', 'phone' => '+201000000001', 'type' => UserTypeEnum::GYM]);
        $trainee = User::firstOrCreate(['email' => 'trainee@demo.test'], $base + ['name' => 'Demo Trainee', 'phone' => '+201000000002', 'type' => UserTypeEnum::TRAINEE]);
        $staff   = User::firstOrCreate(['phone' => '+201000000003'], ['name' => 'Demo Reception', 'type' => UserTypeEnum::STAFF, 'phone_verified_at' => now()]);

        $cairo = City::where('name_en', 'Cairo')->first();

        $gym = Gym::firstOrCreate(['owner_id' => $owner->id, 'name_en' => 'Power Gym'], [
            'name_ar'             => 'باور جيم',
            'description_ar'      => 'جيم متكامل بأحدث الأجهزة',
            'description_en'      => 'Full gym with the latest equipment',
            'phone'               => '+201000000001',
            'country_id'          => $cairo->country_id,
            'city_id'             => $cairo->id,
            'region_id'           => $cairo->regions()->first()?->id,
            'address'             => 'Abbas El Akkad St., Nasr City',
            'lat'                 => 30.0566,
            'lng'                 => 31.3301,
            'equipment'           => ['cardio', 'free_weights', 'resistance', 'sauna'],
            'opens_at'            => '06:00',
            'closes_at'           => '23:59',
            'status'              => GymStatusEnum::APPROVED,
            'reviewed_at'         => now(),
            'freeze_enabled'      => true,
            'negotiation_enabled' => true,
            'sale_enabled'        => true,
        ]);

        $branch = $gym->branches()->firstOrCreate(['is_main' => true], ['name' => 'Main branch', 'address' => 'Nasr City']);
        $gym->staff()->firstOrCreate(['user_id' => $staff->id], [
            'role' => GymStaffRoleEnum::RECEPTION, 'branch_id' => $branch->id, 'permissions' => GymStaffRoleEnum::RECEPTION->defaultPermissions(),
        ]);

        $windows = fn (int $peak, int $mid, int $off) => [
            ['window' => 'off_peak', 'from' => '06:00', 'to' => '11:59', 'price' => $off],
            ['window' => 'mid', 'from' => '12:00', 'to' => '16:59', 'price' => $mid],
            ['window' => 'peak', 'from' => '17:00', 'to' => '23:59', 'price' => $peak],
        ];

        // plans add the any-time window, priced above the others
        $planWindows = fn (int $peak, int $mid, int $off, int $any) => [...$windows($peak, $mid, $off),
            ['window' => 'any_time', 'from' => '06:00', 'to' => '23:59', 'price' => $any]];
        $template = fn (string $en, string $category) => Service::where('name_en', $en)->where('category', $category)->value('key');

        if (! $gym->services()->exists()) {
            $catalog = app(CatalogService::class);
            $catalog->saveService($gym, ['template' => $template('Day pass', 'visit'), 'daily_capacity' => 40, 'negotiation_enabled' => true, 'min_accepted_price' => 50, 'windows' => $windows(100, 80, 60)]);
            $catalog->saveService($gym, ['template' => $template('Sauna', 'visit'), 'daily_capacity' => 10, 'windows' => $windows(150, 120, 100)]);
            $catalog->saveService($gym, ['template' => $template('Personal trainer', 'visit'), 'daily_capacity' => 5, 'windows' => $windows(300, 250, 200)]);
            $catalog->saveService($gym, ['template' => $template('Monthly subscription', 'subscription'), 'kind' => 'monthly', 'daily_capacity' => 100, 'negotiation_enabled' => true, 'min_accepted_price' => 550, 'windows' => $planWindows(900, 750, 600, 1100)]);
            $catalog->saveService($gym, ['template' => $template('Monthly subscription', 'subscription'), 'kind' => 'quarterly', 'daily_capacity' => 100, 'windows' => $planWindows(2400, 2000, 1600, 2900)]);
        }

        $wallets = app(WalletService::class);
        if ((float) $wallets->walletOf($owner)->balance === 0.0) {
            $wallets->credit($owner, 1000, WalletTransactionTypeEnum::TOPUP, null, 'Demo balance');
        }
    }
}
