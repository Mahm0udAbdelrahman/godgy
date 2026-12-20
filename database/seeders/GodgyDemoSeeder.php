<?php

namespace Database\Seeders;

use App\Enums\GymRequestTypeEnum;
use App\Enums\GymStaffRoleEnum;
use App\Enums\StaffPermissionEnum;
use App\Enums\UserTypeEnum;
use App\Models\Booking;
use App\Models\CashPayment;
use App\Models\CheckIn;
use App\Models\City;
use App\Models\Country;
use App\Models\Favorite;
use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\GymOffer;
use App\Models\GymRequest;
use App\Models\GymService;
use App\Models\MarketingAd;
use App\Models\PlatformTransaction;
use App\Models\Rating;
use App\Models\Region;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\SubscriptionSale;
use App\Models\TopupPackage;
use App\Models\TopupRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Notifications\AppNotification;
use App\Services\GymRequestService;
use App\Services\SettingService;
use App\Support\GymFacts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The sample world of the Flutter app's demo mode (DEMO_SEEDER.md from the app team),
 * written to this backend's own tables.
 *
 *   php artisan db:seed --class=GodgyDemoSeeder
 *
 * Every account's password is `password`. Refuses to run in production unless DEMO_SEED_ALLOWED=true
 * (test servers only). Re-running wipes
 * the demo accounts' and demo gyms' data and seeds it again, so it is safe to repeat;
 * nothing else in the database is touched (except the settings and top-up packages below).
 * Dates are relative to the day you seed, in the gyms' time zone.
 */
class GodgyDemoSeeder extends Seeder
{
    private const PASSWORD = 'password';

    /** [email, name, type, phone, height, weight] */
    private const PEOPLE = [
        'ahmed'   => ['ahmed@email.com', 'Ahmed Mohamed', 'trainee', '+201011111111', 178, 80],
        'karim'   => ['owner@godgy.app', 'Karim Hassan', 'owner', '+201022222222', null, null],
        'mona'    => ['staff@godgy.app', 'Mona Ali', 'staff', '+201033333333', null, null],
        'hany'    => ['hany@demo.godgy.test', 'Hany Samir', 'staff', '+201033333334', null, null],
        'rana'    => ['rana@demo.godgy.test', 'Rana Fathy', 'staff', '+201033333335', null, null],
        'omar'    => ['omar@demo.godgy.test', 'Omar Khaled', 'trainee', '+201044444441', 182, 85],
        'sara'    => ['sara@demo.godgy.test', 'Sara Adel', 'trainee', '+201044444442', 165, 60],
        'youssef' => ['youssef@demo.godgy.test', 'Youssef Adel', 'trainee', '+201044444443', 175, 78],
    ];

    /**
     * key => [name_en, name_ar, governorate, area, address, lat, lng, price factor, equipment,
     *         add-ons [name, kind of catalog service, peak, mid, off], rating, rating count, open]
     */
    private const GYMS = [
        'iron'    => ['Iron House', 'أيرون هاوس', 'Cairo', 'Nasr City', 'Abbas El Akkad St., Nasr City', 30.0566, 31.3301, 1.0,
            ['cardio', 'free_weights', 'resistance', 'sauna'], [['Sauna', 50, 40, 30]], 4.8, 124, true],
        'blue'    => ['Blue Fit', 'بلو فيت', 'Cairo', 'Maadi', 'Road 9, Maadi', 29.9602, 31.2569, 0.85,
            ['cardio', 'free_weights', 'resistance'], [], 4.5, 86, true],
        'power'   => ['Power Zone', 'باور زون', 'Cairo', 'New Cairo', '90th St., Fifth Settlement', 30.0074, 31.4913, 1.1,
            ['cardio', 'free_weights', 'resistance', 'cross_fit', 'sauna', 'steam'], [['Sauna', 50, 40, 30], ['Steam room', 45, 35, 25]], 4.7, 152, true],
        'fithub'  => ['Fit Hub', 'فيت هب', 'Giza', 'Dokki', 'Tahrir St., Dokki', 30.0385, 31.2123, 0.95,
            ['cardio', 'free_weights', 'resistance'], [], 4.3, 61, true],
        'olympia' => ['Olympia', 'أوليمبيا', 'Giza', 'Sheikh Zayed', 'Arkan Plaza, Sheikh Zayed', 30.0459, 30.9804, 1.2,
            ['cardio', 'free_weights', 'resistance', 'pool', 'jacuzzi', 'sauna', 'steam'], [['Sauna', 60, 50, 40], ['Steam room', 55, 45, 35]], 4.9, 203, true],
        'golden'  => ['Golden Gym', 'جولدن جيم', 'Alexandria', 'Smouha', 'Victor Emmanuel Sq., Smouha', 31.2156, 29.9553, 0.9,
            ['cardio', 'free_weights'], [], 4.1, 39, false],
    ];

    /**
     * The demo's base prices (Iron House); other gyms are these × their factor.
     * [name, peak, mid, off, any time (plans only), capacity]
     */
    private const BASE = [
        'day_pass'  => ['Day pass', 100, 80, 60, null, 40],
        'monthly'   => ['Monthly plan', 900, 750, 600, 1100, 100],
        'quarterly' => ['Quarterly plan', 2400, 2000, 1600, 2900, 100],
    ];

    private const WINDOWS = [
        'off_peak' => ['06:00', '11:59'], 'mid' => ['12:00', '16:59'], 'peak' => ['17:00', '23:59'],
        'any_time' => ['06:00', '23:59'],
    ];

    /** @var array<string, User> */
    private array $u = [];

    /** @var array<string, Gym> */
    private array $g = [];

    /** @var array<string, array<string, GymService>> gym key => service key => service */
    private array $s = [];

    private Carbon $now;

    public function run(): void
    {
        if (app()->environment('production') && ! config('app.demo_seed_allowed')) {
            throw new RuntimeException('GodgyDemoSeeder holds test accounts with the password "password". It does not run in production. '
                . 'On a test server only, set DEMO_SEED_ALLOWED=true in .env (then php artisan config:clear) and run it again.');
        }
        if (! Country::where('code', 'EG')->exists() || ! Service::where('kind', 'day_pass')->exists()) {
            throw new RuntimeException('Run LocationSeeder and CatalogSeeder first (php artisan db:seed).');
        }

        $this->now = GymFacts::now();

        DB::transaction(function () {
            $this->purge();
            $this->settings();
            $this->locations();
            $this->users();
            $this->gyms();
            $this->staff();
            $this->wallets();
            $this->subscriptionsAndMarket();
            $this->bookingsAndReviews();
            $this->ownerRequests();
            $this->offers();
            $this->marketingAds();
            $this->favourites();
            $this->notifications();
        });

        $this->command?->info('GODGY demo seeded. Sign in with ahmed@email.com, owner@godgy.app or staff@godgy.app — password: ' . self::PASSWORD);
    }

    // ── Clean slate for the demo accounts and gyms only ─────────────────────────────

    private function purge(): void
    {
        $emails = array_merge(
            array_column(self::PEOPLE, 0),
            array_map(fn ($i) => "seller{$i}@demo.godgy.test", range(1001, 1016)),
            array_map(fn ($k) => "owner-{$k}@demo.godgy.test", array_keys(self::GYMS)),
        );
        $users = User::withTrashed()->whereIn('email', $emails)->pluck('id');
        $gyms  = Gym::withTrashed()->whereIn('owner_id', $users)->pluck('id');
        if ($users->isEmpty()) {
            return;
        }

        $byGymOrUser = fn (string $table, string $userColumn) => DB::table($table)
            ->where(fn ($q) => $q->whereIn('gym_id', $gyms)->orWhereIn($userColumn, $users));

        $byGymOrUser('check_ins', 'trainee_id')->delete();               // ratings cascade
        $byGymOrUser('cash_payments', 'trainee_id')->delete();
        $byGymOrUser('subscription_sales', 'seller_id')->delete();       // trials cascade
        DB::table('gym_requests')->whereIn('gym_id', $gyms)->orWhereIn('trainee_id', $users)->delete();
        $byGymOrUser('bookings', 'trainee_id')->delete();
        DB::table('subscriptions')->where(fn ($q) => $q->whereIn('gym_id', $gyms)->orWhereIn('trainee_id', $users))->update(['parent_id' => null]);
        $byGymOrUser('subscriptions', 'trainee_id')->delete();           // freezes cascade
        $byGymOrUser('platform_transactions', 'user_id')->delete();
        $wallets = DB::table('wallets')->whereIn('user_id', $users)->pluck('id');
        DB::table('wallet_transactions')->whereIn('wallet_id', $wallets)->delete();
        DB::table('wallets')->whereIn('id', $wallets)->delete();
        DB::table('topup_requests')->whereIn('user_id', $users)->delete();
        DB::table('notifications')->where('notifiable_type', 'user')->whereIn('notifiable_id', $users)->delete();
        DB::table('favorites')->whereIn('user_id', $users)->delete();
        DB::table('favorites')->where('favoritable_type', 'gym')->whereIn('favoritable_id', $gyms)->delete();
        DB::table('marketing_ads')->whereIn('user_id', $users)->delete();
        DB::table('personal_access_tokens')->where('tokenable_type', 'user')->whereIn('tokenable_id', $users)->delete();

        $services = DB::table('gym_services')->whereIn('gym_id', $gyms)->pluck('id');
        DB::table('price_tiers')->where('priceable_type', 'gym_service')->whereIn('priceable_id', $services)->delete();
        DB::table('gyms')->whereIn('id', $gyms)->delete();               // services, staff, branches, offers, requests… cascade
    }

    // ── /app-configs values and packages ────────────────────────────────────────────

    private function settings(): void
    {
        app(SettingService::class)->set([
            'freeze_fee_rate'          => 30,
            'freeze_packages'          => '3,7,10',
            'sale_buyer_fee_rate'      => 5,
            'negotiation_max_attempts' => 3,
            'low_balance_threshold'    => 500,
            'vodafone_cash_number'     => '010 1234 5678',
            'offer_publishing_fee'     => 25,
            'offer_day_rate_1'         => 25,
            'offer_day_rate_2'         => 45,
            'offer_day_rate_3'         => 60,
            'marketing_paid'           => true,
            'marketing_fee'            => 50,
            'marketing_ad_day_rate_1'  => 50,
            'marketing_ad_day_rate_2'  => 90,
            'marketing_ad_day_rate_3'  => 125,
        ]);

        // The demo's three packages are the ones on sale; any others are switched off (not deleted)
        $keep = [];
        foreach ([['Basic', 'الأساسية', 1000], ['Medium', 'المتوسطة', 2500], ['Large', 'الكبيرة', 5000]] as $i => [$en, $ar, $price]) {
            $keep[] = TopupPackage::updateOrCreate(['name_en' => $en], [
                'name_ar' => $ar, 'price' => $price, 'credit' => $price, 'is_active' => true, 'sort' => $i, 'is_recommended' => $en === 'Medium',
            ])->id;
        }
        TopupPackage::whereNotIn('id', $keep)->update(['is_active' => false]);
    }

    private function locations(): void
    {
        // The demo lists three governorates; Alexandria is off by default in LocationSeeder
        City::whereIn('name_en', ['Cairo', 'Giza', 'Alexandria'])->update(['is_active' => true]);
    }

    // ── People ──────────────────────────────────────────────────────────────────────

    private function users(): void
    {
        $cairo = City::where('name_en', 'Cairo')->first();
        foreach (self::PEOPLE as $key => [$email, $name, $type, $phone, $height, $weight]) {
            $this->u[$key] = $this->person($email, $name, $type, $phone, $height, $weight, $cairo, 'Nasr City');
        }

        // Owners of the other five gyms (the demo leaves them unnamed; they only exist so the gyms have an owner)
        foreach (self::GYMS as $key => $gym) {
            if ($key !== 'iron') {
                $this->u["owner_$key"] = $this->person("owner-{$key}@demo.godgy.test", "{$gym[0]} Owner", 'owner',
                    '+2010555' . str_pad((string) (array_search($key, array_keys(self::GYMS)) + 1), 5, '0', STR_PAD_LEFT), null, null, $cairo, null);
            }
        }

        $first = ['Mahmoud', 'Nour', 'Hassan', 'Laila', 'Mostafa', 'Salma', 'Tarek', 'Dina', 'Amr', 'Heba', 'Ali', 'Mariam', 'Khaled', 'Yasmin', 'Ibrahim', 'Farida'];
        $last  = ['Saeed', 'Mansour', 'Fouad', 'Gamal', 'Nabil', 'Ezzat', 'Ragab', 'Hamdy', 'Lotfy', 'Sobhy', 'Shawky', 'Fawzy', 'Helmy', 'Zaki', 'Wahba', 'Ashraf'];
        foreach (range(1001, 1016) as $i => $id) {
            $this->u["seller$id"] = $this->person("seller{$id}@demo.godgy.test", "{$first[$i]} {$last[$i]}", 'trainee',
                '+2011' . str_pad((string) $id, 8, '0', STR_PAD_LEFT), null, null, $cairo, null);
        }
    }

    private function person(string $email, string $name, string $type, string $phone, ?int $height, ?int $weight, City $city, ?string $area): User
    {
        $user = User::withTrashed()->firstOrNew(['email' => $email]);
        $user->fill([
            'name' => $name, 'phone' => $phone, 'type' => UserTypeEnum::from($type), 'password' => self::PASSWORD,
            'email_verified_at' => now(), 'phone_verified_at' => now(), 'is_active' => true, 'locale' => 'ar',
            'country_id' => $city->country_id, 'city_id' => $city->id,
            'region_id' => $area ? Region::where('city_id', $city->id)->where('name_en', $area)->value('id') : null,
            'height' => $height, 'weight' => $weight, 'deleted_at' => null,
        ])->save();

        return $user;
    }

    // ── Gyms, services and price windows ───────────────────────────────────────────

    private function gyms(): void
    {
        foreach (self::GYMS as $key => [$en, $ar, $gov, $area, $address, $lat, $lng, $factor, $equipment, $addOns, $rating, $count, $open]) {
            $city = City::where('name_en', $gov)->first();
            $gym  = Gym::create([
                'owner_id' => $key === 'iron' ? $this->u['karim']->id : $this->u["owner_$key"]->id,
                'name_en' => $en, 'name_ar' => $ar,
                'description_en' => "$en — a full gym in $area.", 'description_ar' => "$ar — جيم متكامل.",
                'phone' => '+20' . substr((string) (1000000000 + crc32($en) % 99999999), 0, 10),
                'country_id' => $city->country_id, 'city_id' => $city->id,
                'region_id' => Region::where('city_id', $city->id)->where('name_en', $area)->value('id'),
                'address' => $address, 'lat' => $lat, 'lng' => $lng,
                'equipment' => $equipment, 'opens_at' => '06:00', 'closes_at' => '23:59',
                'status' => 'approved', 'reviewed_at' => $this->now->copy()->subMonths(2), 'submitted_at' => $this->now->copy()->subMonths(2),
                'is_open' => $open, 'freeze_enabled' => true, 'negotiation_enabled' => true, 'sale_enabled' => true, 'offers_enabled' => true,
                'rating_avg' => $rating, 'rating_count' => $count,
                'role_permissions' => [
                    'manager'   => StaffPermissionEnum::values(),
                    'reception' => [StaffPermissionEnum::CONFIRM_ENTRY_CASH->value, StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value],
                ],
            ]);
            $this->g[$key] = $gym;

            $gym->branches()->create(['name' => $key === 'iron' ? 'Nasr City' : 'Main branch', 'address' => $address, 'city_id' => $city->id,
                'region_id' => $gym->region_id, 'lat' => $lat, 'lng' => $lng, 'is_main' => true]);
            if ($key === 'iron') {
                $gym->branches()->create(['name' => 'Heliopolis', 'address' => 'El Merghany St., Heliopolis', 'city_id' => $city->id,
                    'region_id' => Region::where('city_id', $city->id)->where('name_en', 'Heliopolis')->value('id'), 'lat' => 30.0911, 'lng' => 31.3225]);
            }

            foreach (self::BASE as $kind => [$name, $peak, $mid, $off, $any, $capacity]) {
                $plan = in_array($kind, ['monthly', 'quarterly'], true);
                $this->s[$key][$kind] = $this->service($gym, $kind, $name, $capacity,
                    [(int) round($peak * $factor), (int) round($mid * $factor), (int) round($off * $factor)],
                    $kind !== 'quarterly', $plan ? (int) round($any * $factor) : null);
            }
            foreach ($addOns as [$name, $peak, $mid, $off]) {
                $this->s[$key][Str::snake($name)] = $this->service($gym, 'add_on', $name, 10, [$peak, $mid, $off], false);
            }
        }
    }

    /**
     * @param int[] $prices [peak, mid, off]
     * @param int|null $anyPrice subscriptions only: the «أي وقت» window, priced above the other three
     */
    private function service(Gym $gym, string $kind, string $name, int $capacity, array $prices, bool $negotiable, ?int $anyPrice = null): GymService
    {
        $catalog = Service::where('name_en', $name)->first()
            ?? Service::where('kind', $kind)->where('is_visible', true)->orderBy('sort')->first()
            ?? Service::where('is_visible', true)->orderBy('sort')->first();   // same fallback as CatalogService::saveService
        $durations = ['monthly' => 30, 'quarterly' => 90];

        $service = $gym->services()->create([
            'service_id' => $catalog->id, 'kind' => $kind, 'name' => $name,
            'duration_days' => $durations[$kind] ?? 1, 'max_attendance' => $capacity, 'is_active' => true,
            'negotiation_enabled' => $negotiable, 'min_accepted_price' => $negotiable ? (int) round(min($prices) * 0.85) : null,
        ]);
        $tiers = [
            ['tier' => 'peak', 'starts_at' => self::WINDOWS['peak'][0], 'ends_at' => self::WINDOWS['peak'][1], 'price' => $prices[0]],
            ['tier' => 'mid', 'starts_at' => self::WINDOWS['mid'][0], 'ends_at' => self::WINDOWS['mid'][1], 'price' => $prices[1]],
            ['tier' => 'off_peak', 'starts_at' => self::WINDOWS['off_peak'][0], 'ends_at' => self::WINDOWS['off_peak'][1], 'price' => $prices[2]],
        ];
        if ($anyPrice !== null) {
            $tiers[] = ['tier' => 'any_time', 'starts_at' => self::WINDOWS['any_time'][0], 'ends_at' => self::WINDOWS['any_time'][1], 'price' => $anyPrice];
        }
        $service->syncPriceTiers($tiers);

        return $service;
    }

    private function price(string $gym, string $service, string $window): int
    {
        return (int) round((float) $this->s[$gym][$service]->priceTiers()->where('tier', $window)->value('price'));
    }

    private function staff(): void
    {
        $iron     = $this->g['iron'];
        $branches = $iron->branches()->orderByDesc('is_main')->pluck('id');
        $reception = [StaffPermissionEnum::CONFIRM_ENTRY_CASH->value, StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value];

        $iron->staff()->create(['user_id' => $this->u['mona']->id, 'role' => GymStaffRoleEnum::RECEPTION, 'branch_id' => $branches[0], 'permissions' => $reception]);
        $iron->staff()->create(['user_id' => $this->u['hany']->id, 'role' => GymStaffRoleEnum::MANAGER, 'branch_id' => $branches[0], 'permissions' => StaffPermissionEnum::values()]);
        $iron->staff()->create(['user_id' => $this->u['rana']->id, 'role' => GymStaffRoleEnum::RECEPTION, 'branch_id' => $branches[1], 'permissions' => $reception]);
    }

    // ── Money: Karim's package (EGP 340) and its ledger ─────────────────────────────

    private function wallets(): void
    {
        foreach (self::GYMS as $key => $gym) {
            if ($key !== 'iron') {   // the other gyms need a balance so their trainees can book
                Wallet::create(['user_id' => $this->u["owner_$key"]->id, 'balance' => 5000]);
            }
        }

        $karim  = $this->u['karim'];
        $wallet = Wallet::create(['user_id' => $karim->id, 'balance' => 340]);
        $topup  = TopupRequest::create([
            'user_id' => $karim->id, 'topup_package_id' => TopupPackage::where('name_en', 'Medium')->value('id'),
            'amount' => 2500, 'credit' => 2500, 'method' => 'vodafone_cash', 'transfer_reference' => 'VF-88213457',
            'sender_phone' => '01022222222', 'status' => 'approved', 'reviewed_at' => $this->now->copy()->subDays(16),
            'created_at' => $this->now->copy()->subDays(16)->subHours(3),
        ]);

        // Oldest first. Entries without a reference are history (commissions on visits not seeded one by one).
        $rows = [[16, 'top_up', 2500, 'Package top-up — Medium (Vodafone Cash)', $topup]];
        $dayPass = [8, 8, 6, 10, 8, 8, 6, 10, 8, 8, 6, 10, 8];
        foreach ($dayPass as $i => $amount) {
            $rows[] = [15 - $i, 'commission', -$amount, 'Commission — Day pass', null];
        }
        $rows[] = [12, 'commission', -75, 'Commission — Monthly plan (Ahmed Mohamed)', null];
        $rows[] = [6, 'commission', -160, 'Commission — Quarterly plan', null];
        $rows[] = [5, 'commission', -8, 'Commission — Day pass (Ahmed Mohamed)', null];
        $rows[] = [0, 'offer_fee', -25, 'Offer publishing fee', null];   // the reference is set in offers()
        $rows[] = [0, 'commission', -6, 'Commission — Day pass (Sara Adel)', null];   // the reference is set in bookingsAndReviews()

        $balance = 340 - array_sum(array_column($rows, 2));
        foreach ($rows as [$daysAgo, $type, $amount, $description, $reference]) {
            $balance += $amount;
            $at = $this->now->copy()->subDays($daysAgo)->setTime(10 + $daysAgo % 8, 15);
            WalletTransaction::create([
                'wallet_id' => $wallet->id, 'type' => $type, 'amount' => abs($amount), 'balance_after' => $balance,
                'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(),
                'description' => $description, 'created_at' => $at, 'updated_at' => $at,
            ]);
            if ($amount < 0) {
                PlatformTransaction::create([
                    'type' => $type === 'offer_fee' ? 'offer_fee' : 'commission', 'amount' => abs($amount),
                    'user_id' => $karim->id, 'gym_id' => $this->g['iron']->id, 'description' => $description,
                    'created_at' => $at, 'updated_at' => $at,
                ]);
            }
        }
    }

    // ── Plans: Ahmed's monthly plan and the resale market ───────────────────────────

    private function subscriptionsAndMarket(): void
    {
        // Ahmed's monthly plan at Iron House: Mid, EGP 750, 30 days, 12 used, 18 left, freeze not used
        $this->plan($this->u['ahmed'], 'iron', 'monthly', 'mid', 750, 12);

        // The resale market: 16 other trainees' plans and one of Ahmed's own (Power Zone)
        $gyms   = ['iron', 'blue', 'power', 'fithub', 'olympia'];
        $tiers  = ['peak', 'mid', 'off_peak'];
        foreach (range(1001, 1016) as $i => $id) {
            $gym  = $gyms[$i % count($gyms)];
            $kind = $i % 4 === 3 ? 'quarterly' : 'monthly';
            $tier = $tiers[$i % 3];
            $used = $kind === 'monthly' ? 4 + ($i * 3) % 20 : 15 + ($i * 7) % 60;
            $plan = $this->plan($this->u["seller$id"], $gym, $kind, $tier, $this->price($gym, $kind, $tier), $used);
            $this->listing($plan, (int) (round($plan->price * $plan->remainingDays() / $plan->duration_days * 0.8 / 10) * 10));
        }

        $ahmedsPower = $this->plan($this->u['ahmed'], 'power', 'monthly', 'off_peak', $this->price('power', 'monthly', 'off_peak'), 10);
        $this->listing($ahmedsPower, 450);
    }

    private function plan(User $trainee, string $gym, string $kind, string $tier, int $price, int $daysUsed, string $status = 'active'): Subscription
    {
        $service = $this->s[$gym][$kind];
        $starts  = $this->now->copy()->subDays($daysUsed)->setTime(9, 0);

        return Subscription::create([
            'trainee_id' => $trainee->id, 'gym_id' => $this->g[$gym]->id, 'subscription_plan_id' => $service->id,
            'type' => $kind, 'duration_days' => $service->duration_days, 'tier' => $tier,
            'window_starts_at' => self::WINDOWS[$tier][0], 'window_ends_at' => self::WINDOWS[$tier][1],
            'price' => $price, 'status' => $status,
            'starts_at' => $status === 'active' ? $starts->copy()->utc() : null,
            'ends_at' => $status === 'active' ? $starts->copy()->addDays($service->duration_days)->utc() : null,
            'requested_start_at' => $status === 'active' ? null : now(),
            'freeze_used' => false,
            'created_at' => $starts->copy()->subDay(),
        ]);
    }

    private function listing(Subscription $plan, int $askingPrice): SubscriptionSale
    {
        return SubscriptionSale::create([
            'subscription_id' => $plan->id, 'seller_id' => $plan->trainee_id, 'gym_id' => $plan->gym_id,
            'remaining_days' => $plan->remainingDays(), 'app_price' => $askingPrice,
            'min_accepted_price' => round($askingPrice * 0.9), 'seller_fee_rate' => 3, 'buyer_fee_rate' => 5,
            'status' => 'listed', 'created_at' => $this->now->copy()->subDays(2),
        ]);
    }

    // ── Bookings, visits and Ahmed's reviews ────────────────────────────────────────

    private function bookingsAndReviews(): void
    {
        $today    = $this->now->copy()->startOfDay();
        $requests = app(GymRequestService::class);
        $mona     = $this->u['mona'];

        // Ahmed: today at Iron House (the code to type in the Orders tab), tomorrow at Power Zone, and history
        $b4827 = $this->booking('GD-4827', 'ahmed', 'iron', 'day_pass', 'mid', $today, 'booked');
        $b5531 = $this->booking('GD-5531', 'ahmed', 'power', 'day_pass', 'peak', $today->copy()->addDay(), 'booked');
        $b3315 = $this->booking('GD-3315', 'ahmed', 'fithub', 'day_pass', 'off_peak', $today, 'cash_confirmed');
        $b2210 = $this->booking('GD-2210', 'ahmed', 'iron', 'day_pass', 'mid', $today->copy()->subDays(5), 'completed');
        $b1904 = $this->booking('GD-1904', 'ahmed', 'olympia', 'day_pass', 'peak', $today->copy()->subDays(3), 'disputed');
        $this->booking('GD-0893', 'ahmed', 'blue', 'day_pass', 'mid', $today->copy()->subDays(8), 'cancelled');

        // The queue at Iron House: Omar and Sara
        $omarToday    = $this->booking('GD-6120', 'omar', 'iron', 'day_pass', 'peak', $today, 'booked');
        $omarTomorrow = $this->booking('GD-6121', 'omar', 'iron', 'sauna', 'mid', $today->copy()->addDay(), 'booked');
        $saraToday    = $this->booking('GD-7340', 'sara', 'iron', 'day_pass', 'off_peak', $today, 'cash_confirmed');
        $saraTomorrow = $this->booking('GD-7341', 'sara', 'iron', 'day_pass', 'peak', $today->copy()->addDay(), 'booked');

        // Waiting bookings are rows in the owner's Orders tab
        foreach ([$b4827, $b5531, $omarToday, $omarTomorrow, $saraTomorrow] as $booking) {
            $requests->open(GymRequestTypeEnum::BOOKING, $booking->gym, $booking->trainee, $booking, (float) $booking->price,
                $booking->gymService->displayName(), $booking->branch_id);
        }

        // Cash taken at reception: waiting for the trainee to approve the amount
        $this->cash($b3315, null, 'pending');
        $saraCash = $this->cash($saraToday, $mona, 'pending');
        WalletTransaction::where('description', 'Commission — Day pass (Sara Adel)')
            ->whereHas('wallet', fn ($q) => $q->where('user_id', $this->u['karim']->id))
            ->update(['reference_type' => 'cash_payment', 'reference_id' => $saraCash->id]);
        $this->cash($b2210, $mona, 'confirmed');
        $this->cash($b1904, null, 'rejected');

        // Ahmed's six ratings: GD-2210 and five earlier visits
        $this->review($b2210, 5, ['cleanliness', 'coaches'], 'Clean place and the coaches really help.');
        $visits = [
            ['power', 'peak', 12, 4, ['equipment', 'crowding'], 'Great machines, but crowded after 7.'],
            ['blue', 'mid', 18, 4, ['reception'], 'Friendly reception, quick check-in.'],
            ['fithub', 'off_peak', 25, 3, ['crowding'], 'OK for the price. Morning is quiet.'],
            ['olympia', 'mid', 33, 5, ['equipment', 'cleanliness'], 'The pool and sauna are worth it.'],
            ['iron', 'off_peak', 41, 5, ['coaches'], 'My favourite gym. Coach Hany is great.'],
        ];
        foreach ($visits as $i => [$gym, $tier, $daysAgo, $stars, $tags, $comment]) {
            $visit = $this->booking('GD-30' . ($i + 1) . '0', 'ahmed', $gym, 'day_pass', $tier, $today->copy()->subDays($daysAgo), 'completed');
            $this->cash($visit, null, 'confirmed');
            $this->review($visit, $stars, $tags, $comment);
        }
    }

    private function booking(string $code, string $trainee, string $gym, string $service, string $tier, Carbon $day, string $status): Booking
    {
        $gymService = $this->s[$gym][$service];
        $start      = $day->copy()->setTimeFromTimeString(self::WINDOWS[$tier][0])->addMinutes(40);
        $entered    = in_array($status, ['checked_in', 'cash_confirmed', 'completed', 'disputed'], true);

        return Booking::create([
            'code' => $code, 'trainee_id' => $this->u[$trainee]->id, 'gym_id' => $this->g[$gym]->id,
            'branch_id' => $this->g[$gym]->branches()->where('is_main', true)->value('id'),
            'gym_service_id' => $gymService->id, 'booking_date' => $day->toDateString(), 'tier' => $tier,
            'window_starts_at' => self::WINDOWS[$tier][0], 'window_ends_at' => self::WINDOWS[$tier][1],
            'price' => $this->price($gym, $service, $tier), 'status' => $status,
            'checked_in_at' => $entered ? $start->copy()->utc() : null,
            'cash_confirmed_at' => $entered ? $start->copy()->addMinutes(2)->utc() : null,
            'disputed_at' => $status === 'disputed' ? $start->copy()->addMinutes(20)->utc() : null,
            'dispute_reason' => $status === 'disputed' ? 'I paid less than this.' : null,
            'cancelled_at' => $status === 'cancelled' ? $day->copy()->subHours(5)->utc() : null,
            'created_at' => $day->copy()->subHours(14)->utc(),
        ])->load(['gym', 'trainee', 'gymService.service']);
    }

    private function cash(Booking $booking, ?User $by, string $status): CashPayment
    {
        $amount = (float) $booking->price;
        $rate   = (float) $booking->gymService->service->commission_rate;
        $at     = $booking->cash_confirmed_at ?? now();

        $checkIn = CheckIn::create([
            'gym_id' => $booking->gym_id, 'branch_id' => $booking->branch_id, 'trainee_id' => $booking->trainee_id,
            'booking_id' => $booking->id, 'checked_in_by' => $by?->id, 'method' => 'code', 'created_at' => $booking->checked_in_at, 'updated_at' => $booking->checked_in_at,
        ]);
        $payment = CashPayment::create([
            'gym_id' => $booking->gym_id, 'trainee_id' => $booking->trainee_id, 'payable_type' => 'booking', 'payable_id' => $booking->id,
            'amount' => $amount, 'amount_received' => $amount, 'commission_rate' => $rate, 'commission_amount' => round($amount * $rate / 100),
            'status' => $status, 'received_by' => $by?->id, 'reference' => 'TX-' . strtoupper(Str::random(5)),
            'summary' => $booking->gymService->displayName(), 'add_on_ids' => [],
            'trainee_responded_at' => $status === 'pending' ? null : $at, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $booking->setRelation('seededCheckIn', $checkIn);

        return $payment;
    }

    private function review(Booking $booking, int $stars, array $tags, string $comment): void
    {
        $at = Carbon::parse($booking->checked_in_at)->addHours(3);
        Rating::create([
            'check_in_id' => $booking->getRelation('seededCheckIn')->id, 'booking_id' => $booking->id, 'gym_id' => $booking->gym_id,
            'trainee_id' => $booking->trainee_id, 'rater_id' => $booking->trainee_id, 'target' => 'gym',
            'stars' => $stars, 'tags' => $tags, 'comment' => $comment, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    // ── The owner's pending requests: membership, freeze, monthly plan, resale ──────

    private function ownerRequests(): void
    {
        $iron     = $this->g['iron'];
        $requests = app(GymRequestService::class);

        // Membership: Youssef asks to join Iron House
        $membership = GymMembership::create(['gym_id' => $iron->id, 'trainee_id' => $this->u['youssef']->id, 'status' => 'pending']);
        $requests->open(GymRequestTypeEnum::MEMBERSHIP, $iron, $this->u['youssef'], $membership, 0, __('Membership request'));

        // Unfreeze: Omar froze his monthly plan 7 days, 3 days ago (fee 30 % of 7 days, owed), and
        // now asks to unfreeze — reception collects the fee in cash and confirms
        $omarsPlan = $this->plan($this->u['omar'], 'iron', 'monthly', 'off_peak', $this->price('iron', 'monthly', 'off_peak'), 9);
        $fee       = (int) ceil($omarsPlan->price / $omarsPlan->duration_days * 0.30 * 7);
        $freeze    = SubscriptionFreeze::create([
            'subscription_id' => $omarsPlan->id, 'days' => 7, 'fee' => $fee, 'fee_status' => SubscriptionFreeze::FEE_OWED,
            'starts_at' => $this->now->copy()->subDays(3)->startOfDay()->utc(), 'ends_at' => $this->now->copy()->addDays(4)->startOfDay()->utc(),
            'status' => 'active',
        ]);
        $omarsPlan->update(['freeze_used' => true, 'ends_at' => $omarsPlan->ends_at->copy()->addDays(7)]);
        $requests->open(GymRequestTypeEnum::UNFREEZE, $iron, $this->u['omar'], $freeze, $fee, 'Unfreeze · Monthly · 7-day freeze');

        // Monthly plan: Sara asks for a Peak monthly plan, paid in cash at the gym
        $sarasPlan = $this->plan($this->u['sara'], 'iron', 'monthly', 'peak', $this->price('iron', 'monthly', 'peak'), 0, 'pending_payment');
        $requests->open(GymRequestTypeEnum::SUBSCRIPTION, $iron, $this->u['sara'], $sarasPlan, (float) $sarasPlan->price, 'Monthly plan · Peak');

        // Resale: Youssef buys a plan another trainee sells at Iron House — his activation booking waits
        // for reception like any booking (code at the desk, cash, his approval)
        $sale = SubscriptionSale::with(['gym', 'subscription', 'seller'])->where('gym_id', $iron->id)->where('status', 'listed')
            ->where('seller_id', '!=', $this->u['ahmed']->id)->first();
        app(\App\Services\SubscriptionSaleService::class)->reserve($sale, $this->u['youssef'], (int) round((float) $sale->app_price));

        GymRequest::where('gym_id', $iron->id)->whereIn('type', ['membership', 'unfreeze', 'subscription', 'resale'])
            ->get()->each(fn ($r, $i) => $r->forceFill(['created_at' => $this->now->copy()->subMinutes(25 + $i * 40)])->save());
    }

    // ── Today's offers (both end at 23:59 today) ────────────────────────────────────

    private function offers(): void
    {
        $until = $this->now->copy()->setTime(23, 59, 59);
        foreach ([['power', 90], ['iron', 95]] as [$gym, $price]) {
            $offer = GymOffer::create([
                'gym_id' => $this->g[$gym]->id, 'title' => 'Day pass + Sauna', 'price' => $price, 'reach' => 'governorate',
                'starts_on' => $this->now->toDateString(), 'ends_on' => $this->now->toDateString(), 'valid_until' => $until->copy()->utc(),
                'booking_method' => 'app_today', 'duration_days' => 1, 'show_negotiation' => false, 'publishing_fee' => 25, 'is_active' => true,
            ]);
            $offer->services()->sync([$this->s[$gym]['day_pass']->id, $this->s[$gym]['sauna']->id]);

            if ($gym === 'iron') {
                WalletTransaction::where('type', 'offer_fee')->whereHas('wallet', fn ($q) => $q->where('user_id', $this->u['karim']->id))
                    ->update(['reference_type' => 'gym_offer', 'reference_id' => $offer->id]);
            }
        }
    }

    // ── The marketing board: 16 classifieds and Karim's two ads ─────────────────────

    private function marketingAds(): void
    {
        $ads = [
            ['Whey protein 2 kg — sealed', 'supplements', 1850], ['Adjustable dumbbells 2×24 kg', 'equipment', 6500],
            ['10 PT sessions — Nasr City', 'pt_packages', 2500], ['Creatine 300 g', 'supplements', 650],
            ['Foldable treadmill, used 6 months', 'equipment', 14000], ['Yoga mat + blocks', 'equipment', 450],
            ['Online coaching — 3 months', 'pt_packages', 1800], ['Mass gainer 3 kg', 'supplements', 1400],
            ['Olympic barbell 20 kg', 'equipment', 3200], ['Boxing gloves 12 oz', 'other', 900],
            ['Nutrition plan + follow-up', 'pt_packages', 700], ['BCAA 400 g', 'supplements', 800],
            ['Resistance bands set', 'equipment', 350], ['Gym bag, new', 'other', 600],
            ['8 PT sessions — Maadi', 'pt_packages', 2000], ['Pre-workout 30 servings', 'supplements', 950],
        ];
        foreach ($ads as $i => [$title, $category, $price]) {
            $seller = $this->u['seller' . (1001 + $i)];
            $at     = $this->now->copy()->subHours(2 + $i * 5);
            MarketingAd::create([
                'user_id' => $seller->id, 'seller_name' => $seller->name, 'title' => $title, 'description' => "$title. Contact me for details.",
                'contact_phone' => $seller->phone, 'price' => $price, 'category' => $category, 'duration_days' => 3,
                'fee' => 0, 'payment_method' => 'free', 'status' => 'live',
                'published_at' => $at, 'expires_at' => $at->copy()->addDays(3), 'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        $karim = $this->u['karim'];
        MarketingAd::create([
            'user_id' => $karim->id, 'seller_name' => 'Iron House', 'title' => 'Iron House — summer membership 20 % off',
            'description' => 'Monthly and quarterly plans 20 % off until the end of the month.', 'contact_phone' => $karim->phone,
            'price' => 600, 'category' => 'other', 'duration_days' => 1, 'fee' => 50, 'day_price' => 50,
            'payment_method' => 'manual_transfer', 'transfer_reference' => 'VF-77120034', 'status' => 'live',
            'published_at' => $this->now->copy()->subHours(3), 'expires_at' => $this->now->copy()->addHours(21),
        ]);
        MarketingAd::create([
            'user_id' => $karim->id, 'seller_name' => 'Iron House', 'title' => 'Personal training at Iron House',
            'description' => '12 sessions with a certified coach.', 'contact_phone' => $karim->phone,
            'price' => 3000, 'category' => 'pt_packages', 'duration_days' => 2, 'fee' => 180, 'day_price' => 90,
            'payment_method' => 'manual_transfer', 'transfer_reference' => 'VF-77120981', 'status' => 'pending',
        ]);
    }

    private function favourites(): void
    {
        $ahmed = $this->u['ahmed'];
        Favorite::create(['user_id' => $ahmed->id, 'favoritable_type' => 'marketing_ad',
            'favoritable_id' => MarketingAd::where('user_id', $this->u['seller1002']->id)->value('id')]);
        Favorite::create(['user_id' => $ahmed->id, 'favoritable_type' => 'gym', 'favoritable_id' => $this->g['power']->id]);
    }

    // ── Ahmed's bell: 20 notifications, the first three unread ──────────────────────

    private function notifications(): void
    {
        $ahmed = $this->u['ahmed'];
        $b     = fn (string $code) => Booking::where('code', $code)->value('id');
        $plan  = Subscription::where('trainee_id', $ahmed->id)->where('gym_id', $this->g['iron']->id)->value('id');
        $sale  = SubscriptionSale::where('seller_id', $ahmed->id)->value('id');

        // [key, params, data, hours ago]; newest first
        $items = [
            ['payment_pending', ['gym' => 'Fit Hub', 'amount' => $this->price('fithub', 'day_pass', 'off_peak')], ['booking_id' => $b('GD-3315')], 1],
            ['sale_trial', ['buyer' => 'Mahmoud Saeed'], ['subscription_sale_id' => $sale], 3],
            ['subscription_expiring', ['gym' => 'Iron House', 'days' => 18], ['subscription_id' => $plan], 6],
            ['subscription_confirmed', [], ['subscription_id' => $plan], 24 * 12],
            ['payment_pending', ['gym' => 'Iron House', 'amount' => 80], ['booking_id' => $b('GD-2210')], 24 * 5],
            ['booking_rejected', ['gym' => 'Blue Fit'], ['booking_id' => $b('GD-0893')], 24 * 8],
            ['gym_closed', ['gym' => 'Golden Gym'], ['gym_id' => $this->g['golden']->id], 24 * 9],
            ['marketing_published', ['title' => 'Whey protein 2 kg — sealed'], ['marketing_ad_id' => MarketingAd::where('user_id', $this->u['seller1001']->id)->value('id')], 24 * 10],
            ['membership_accepted', ['gym' => 'Power Zone'], ['gym_id' => $this->g['power']->id], 24 * 11],
            ['request_rejected', ['reason' => 'The freeze dates were not available.'], ['subscription_id' => $plan], 24 * 13],
            ['gym_opened', ['gym' => 'Olympia'], ['gym_id' => $this->g['olympia']->id], 24 * 14],
            ['payment_pending', ['gym' => 'Power Zone', 'amount' => $this->price('power', 'day_pass', 'peak')], ['booking_id' => $b('GD-3010')], 24 * 12],
            ['payment_pending', ['gym' => 'Blue Fit', 'amount' => $this->price('blue', 'day_pass', 'mid')], ['booking_id' => $b('GD-3020')], 24 * 18],
            ['payment_pending', ['gym' => 'Fit Hub', 'amount' => $this->price('fithub', 'day_pass', 'off_peak')], ['booking_id' => $b('GD-3030')], 24 * 25],
            ['payment_pending', ['gym' => 'Olympia', 'amount' => $this->price('olympia', 'day_pass', 'mid')], ['booking_id' => $b('GD-3040')], 24 * 33],
            ['payment_pending', ['gym' => 'Iron House', 'amount' => $this->price('iron', 'day_pass', 'off_peak')], ['booking_id' => $b('GD-3050')], 24 * 41],
            ['freeze_confirmed', ['days' => 3], ['gym_id' => $this->g['iron']->id], 24 * 45],
            ['membership_accepted', ['gym' => 'Iron House'], ['gym_id' => $this->g['iron']->id], 24 * 50],
            ['subscription_confirmed', [], ['gym_id' => $this->g['iron']->id], 24 * 52],
            ['marketing_published', ['title' => 'Yoga mat + blocks'], ['marketing_ad_id' => MarketingAd::where('user_id', $this->u['seller1006']->id)->value('id')], 24 * 55],
        ];

        foreach (array_reverse($items, true) as $i => [$key, $params, $data, $hoursAgo]) {
            $at      = now()->subHours($hoursAgo);
            $payload = array_merge($data, [
                'type'     => $key,
                'title_ar' => __("notify.$key.title", $params, 'ar'), 'body_ar' => __("notify.$key.body", $params, 'ar'),
                'title_en' => __("notify.$key.title", $params, 'en'), 'body_en' => __("notify.$key.body", $params, 'en'),
            ]);
            $ahmed->notify(new AppNotification($payload));
            $ahmed->notifications()->latest('number')->first()->forceFill([
                'created_at' => $at, 'updated_at' => $at, 'read_at' => $i < 3 ? null : $at->copy()->addMinutes(30),
            ])->save();
        }
    }
}
