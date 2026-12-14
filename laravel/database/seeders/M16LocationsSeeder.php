<?php

namespace Database\Seeders;

use App\Models\LocationArea;
use Illuminate\Database\Seeder;

/**
 * Module 16A — reference location list (NOT demo data): Bangladesh divisions -> districts, plus provinces for
 * PK / NP / LK. Idempotent: a country is only seeded when it has no rows yet, so admin edits are never overwritten.
 *   php artisan db:seed --class=M16LocationsSeeder --force
 */
class M16LocationsSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            'BD' => [
                'Barishal' => ['Barguna', 'Barishal', 'Bhola', 'Jhalokathi', 'Patuakhali', 'Pirojpur'],
                'Chattogram' => ['Bandarban', 'Brahmanbaria', 'Chandpur', 'Chattogram', "Cox's Bazar", 'Cumilla', 'Feni', 'Khagrachhari', 'Lakshmipur', 'Noakhali', 'Rangamati'],
                'Dhaka' => ['Dhaka', 'Faridpur', 'Gazipur', 'Gopalganj', 'Kishoreganj', 'Madaripur', 'Manikganj', 'Munshiganj', 'Narayanganj', 'Narsingdi', 'Rajbari', 'Shariatpur', 'Tangail'],
                'Khulna' => ['Bagerhat', 'Chuadanga', 'Jashore', 'Jhenaidah', 'Khulna', 'Kushtia', 'Magura', 'Meherpur', 'Narail', 'Satkhira'],
                'Mymensingh' => ['Jamalpur', 'Mymensingh', 'Netrokona', 'Sherpur'],
                'Rajshahi' => ['Bogura', 'Chapai Nawabganj', 'Joypurhat', 'Naogaon', 'Natore', 'Pabna', 'Rajshahi', 'Sirajganj'],
                'Rangpur' => ['Dinajpur', 'Gaibandha', 'Kurigram', 'Lalmonirhat', 'Nilphamari', 'Panchagarh', 'Rangpur', 'Thakurgaon'],
                'Sylhet' => ['Habiganj', 'Moulvibazar', 'Sunamganj', 'Sylhet'],
            ],
            'PK' => array_fill_keys(['Punjab', 'Sindh', 'Khyber Pakhtunkhwa', 'Balochistan', 'Islamabad Capital Territory', 'Gilgit-Baltistan', 'Azad Kashmir'], []),
            'NP' => array_fill_keys(['Koshi', 'Madhesh', 'Bagmati', 'Gandaki', 'Lumbini', 'Karnali', 'Sudurpashchim'], []),
            'LK' => array_fill_keys(['Central', 'Eastern', 'North Central', 'Northern', 'North Western', 'Sabaragamuwa', 'Southern', 'Uva', 'Western'], []),
        ];

        foreach ($data as $country => $regions) {
            if (LocationArea::where('country', $country)->exists()) {
                $this->command?->info("M16 locations: {$country} already present, skipped");

                continue;
            }
            $i = 0;
            foreach ($regions as $region => $cities) {
                $r = LocationArea::create(['country' => $country, 'type' => 'region', 'name' => $region, 'sort' => $i++, 'active' => true]);
                foreach ($cities as $j => $city) {
                    LocationArea::create(['country' => $country, 'type' => 'city', 'parent_id' => $r->id, 'name' => $city, 'sort' => $j, 'active' => true]);
                }
            }
            $this->command?->info("M16 locations: seeded {$country}");
        }
    }
}
