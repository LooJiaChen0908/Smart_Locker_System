<?php

namespace Database\Seeders;

use App\Models\Locker;
use Illuminate\Database\Seeder;

class LockerSeeder extends Seeder
{
    public function run(): void
    {
        $lockers = [
            ['code' => 'L-A01', 'location' => 'Lobby North - Zone A', 'size' => Locker::SMALL],
            ['code' => 'L-A02', 'location' => 'Lobby North - Zone A', 'size' => Locker::SMALL],
            ['code' => 'L-A03', 'location' => 'Lobby North - Zone A', 'size' => Locker::SMALL],
            ['code' => 'L-A04', 'location' => 'Lobby North - Zone A', 'size' => Locker::SMALL],
            ['code' => 'L-A05', 'location' => 'Lobby North - Zone A', 'size' => Locker::SMALL],
            ['code' => 'L-B01', 'location' => 'Lobby North - Zone B', 'size' => Locker::MEDIUM],
            ['code' => 'L-B02', 'location' => 'Lobby North - Zone B', 'size' => Locker::MEDIUM],
            ['code' => 'L-B03', 'location' => 'Lobby North - Zone B', 'size' => Locker::MEDIUM],
            ['code' => 'L-B04', 'location' => 'Lobby North - Zone B', 'size' => Locker::MEDIUM],
            ['code' => 'L-B05', 'location' => 'Lobby North - Zone B', 'size' => Locker::MEDIUM],
            ['code' => 'L-B06', 'location' => 'Lobby North - Zone B', 'size' => Locker::MEDIUM],
            ['code' => 'L-C01', 'location' => 'Lobby South - Zone C', 'size' => Locker::LARGE],
            ['code' => 'L-C02', 'location' => 'Lobby South - Zone C', 'size' => Locker::LARGE],
            ['code' => 'L-C03', 'location' => 'Lobby South - Zone C', 'size' => Locker::LARGE],
            ['code' => 'L-C04', 'location' => 'Lobby South - Zone C', 'size' => Locker::LARGE],
        ];

        foreach ($lockers as $definition) {
            if (! Locker::query()->where('code', $definition['code'])->exists()) {
                $locker = new Locker($definition);
                $locker->status = Locker::AVAILABLE;
                $locker->save();
            }
        }
    }
}
