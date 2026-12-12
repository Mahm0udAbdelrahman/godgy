<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Database\Seeder;

/**
 * Egypt and its governorates. Only Cairo and Giza are switched on at launch;
 * the admin opens the others from the dashboard.
 */
class LocationSeeder extends Seeder
{
    private const GOVERNORATES = [
        ['القاهرة', 'Cairo', true, [['مدينة نصر', 'Nasr City'], ['مصر الجديدة', 'Heliopolis'], ['المعادي', 'Maadi'], ['التجمع الخامس', 'New Cairo']]],
        ['الجيزة', 'Giza', true, [['الدقي', 'Dokki'], ['المهندسين', 'Mohandessin'], ['الشيخ زايد', 'Sheikh Zayed'], ['٦ أكتوبر', '6th of October']]],
        ['الإسكندرية', 'Alexandria', false, [['سموحة', 'Smouha'], ['سيدي جابر', 'Sidi Gaber']]],
        ['القليوبية', 'Qalyubia', false, []],
        ['الدقهلية', 'Dakahlia', false, []],
        ['الشرقية', 'Sharqia', false, []],
        ['الغربية', 'Gharbia', false, []],
        ['المنوفية', 'Monufia', false, []],
        ['البحيرة', 'Beheira', false, []],
        ['كفر الشيخ', 'Kafr El Sheikh', false, []],
        ['دمياط', 'Damietta', false, []],
        ['بورسعيد', 'Port Said', false, []],
        ['الإسماعيلية', 'Ismailia', false, []],
        ['السويس', 'Suez', false, []],
        ['الفيوم', 'Faiyum', false, []],
        ['بني سويف', 'Beni Suef', false, []],
        ['المنيا', 'Minya', false, []],
        ['أسيوط', 'Asyut', false, []],
        ['سوهاج', 'Sohag', false, []],
        ['قنا', 'Qena', false, []],
        ['الأقصر', 'Luxor', false, []],
        ['أسوان', 'Aswan', false, []],
        ['البحر الأحمر', 'Red Sea', false, []],
        ['مطروح', 'Matrouh', false, []],
        ['شمال سيناء', 'North Sinai', false, []],
        ['جنوب سيناء', 'South Sinai', false, []],
        ['الوادي الجديد', 'New Valley', false, []],
    ];

    public function run(): void
    {
        $egypt = Country::firstOrCreate(['code' => 'EG'], [
            'name_ar' => 'مصر', 'name_en' => 'Egypt', 'currency' => 'EGP', 'phone_code' => '+20',
        ]);

        foreach (self::GOVERNORATES as [$ar, $en, $active, $regions]) {
            $city = City::firstOrCreate(['country_id' => $egypt->id, 'name_en' => $en], ['name_ar' => $ar, 'is_active' => $active]);

            foreach ($regions as [$regionAr, $regionEn]) {
                Region::firstOrCreate(['city_id' => $city->id, 'name_en' => $regionEn], ['name_ar' => $regionAr]);
            }
        }
    }
}
