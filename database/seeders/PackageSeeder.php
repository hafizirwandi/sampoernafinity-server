<?php

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\Package;
use Illuminate\Database\Seeder;

class PackageSeeder extends Seeder
{
    /**
     * Starter packages so the desktop "Paket" page and the Midtrans checkout
     * have something to sell out of the box. Only runs when there are no
     * packages yet — real pricing is managed in Admin → Paket.
     */
    public function run(): void
    {
        if (Package::query()->exists()) {
            return;
        }

        $packages = [
            [
                'name' => 'Basic',
                'slug' => 'basic',
                'price' => 25000,
                'duration_unit' => 'month',
                'description' => 'Aksi & Event + overlay untuk live TikTok.',
                'features' => ['interaksi-aktivitas'],
            ],
            [
                'name' => 'Pro',
                'slug' => 'pro',
                'price' => 75000,
                'duration_unit' => 'month',
                'description' => 'Semua fitur Basic + Soundboard dan Baca komentar (TTS).',
                'features' => ['interaksi-aktivitas', 'soundboard', 'tts'],
            ],
        ];

        foreach ($packages as $data) {
            $featureKeys = $data['features'];
            unset($data['features']);

            $package = Package::create([...$data, 'is_active' => true]);
            $package->features()->sync(Feature::query()->whereIn('key', $featureKeys)->pluck('id'));
        }
    }
}
