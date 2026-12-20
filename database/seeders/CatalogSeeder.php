<?php

namespace Database\Seeders;

use App\Enums\ServiceCategoryEnum;
use App\Models\EquipmentTemplate;
use App\Models\Service;
use App\Models\TopupPackage;
use App\Services\SettingService;
use Illuminate\Database\Seeder;

/**
 * Default service catalog, equipment templates, the three top-up packages and settings.
 * All values can be changed later from the dashboard.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        // [ar, en, commission %, kind]. Visit section: one row per service, its own kind.
        $visits = [
            ['حصة جيم (يوم)', 'Day pass', 10, 'day_pass'],
            ['مدرب خاص', 'Personal trainer', 12, 'personal_trainer'],
            ['خدمة إضافية', 'Add-on', 10, 'add_on'],
            ['حمام سباحة', 'Swimming pool', 10, 'add_on'],
            ['ساونا', 'Sauna', 10, 'add_on'],
            ['جاكوزي', 'Jacuzzi', 10, 'add_on'],
            ['كروس فيت', 'CrossFit', 10, 'add_on'],
            ['يوجا', 'Yoga', 10, 'add_on'],
            ['ملاكمة', 'Boxing', 10, 'add_on'],
            ['متابعة تغذية', 'Nutrition follow-up', 12, 'add_on'],
        ];
        // Subscription section: the same services again, each offered monthly or quarterly by the gym
        $subscriptions = [
            ['اشتراك شهري', 'Monthly subscription', 10, 'monthly'],
            ['اشتراك ربع سنوي', 'Quarterly subscription', 8, 'quarterly'],
            ['مدرب خاص', 'Personal trainer', 12, 'monthly'],
            ['حمام سباحة', 'Swimming pool', 10, 'monthly'],
            ['كروس فيت', 'CrossFit', 10, 'monthly'],
            ['يوجا', 'Yoga', 10, 'monthly'],
            ['ملاكمة', 'Boxing', 10, 'monthly'],
        ];
        foreach ([[ServiceCategoryEnum::VISIT, $visits], [ServiceCategoryEnum::SUBSCRIPTION, $subscriptions]] as [$category, $rows]) {
            foreach ($rows as $i => [$ar, $en, $rate, $kind]) {
                Service::firstOrCreate(
                    ['name_en' => $en, 'category' => $category->value],
                    ['name_ar' => $ar, 'commission_rate' => $rate, 'kind' => $kind, 'sort' => $i],
                );
            }
        }

        $equipment = [
            ['جهاز مشي', 'Treadmill'], ['دراجة ثابتة', 'Stationary bike'], ['أوزان حرة', 'Free weights'],
            ['بنش ضغط', 'Bench press'], ['جهاز سميث', 'Smith machine'], ['جهاز كيبل', 'Cable machine'],
            ['جهاز إليبتيكال', 'Elliptical'], ['جهاز تجديف', 'Rowing machine'],
        ];
        foreach ($equipment as [$ar, $en]) {
            EquipmentTemplate::firstOrCreate(['name_en' => $en], ['name_ar' => $ar]);
        }

        $packages = [
            ['الباقة البرونزية', 'Bronze package', 500, 500],
            ['الباقة الفضية', 'Silver package', 1000, 1050],
            ['الباقة الذهبية', 'Gold package', 2000, 2200],
        ];
        foreach ($packages as $i => [$ar, $en, $price, $credit]) {
            TopupPackage::firstOrCreate(['name_en' => $en], ['name_ar' => $ar, 'price' => $price, 'credit' => $credit, 'sort' => $i, 'is_recommended' => $i === 1]);
        }

        // Store the defaults so they are visible and editable in the dashboard
        $settings = app(SettingService::class);
        $settings->set(array_map(fn ($meta) => $meta[0], SettingService::DEFAULTS));
    }
}
