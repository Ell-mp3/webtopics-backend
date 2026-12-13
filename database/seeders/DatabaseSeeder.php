<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'e.declercq06@gmail.com'],
            ['name' => 'Emma', 'password' => Str::password(32)],
        );

        $this->call([
            CategorySeeder::class,
            PlaceSeeder::class,
            FeedSourceSeeder::class,
        ]);

        $exitCode = Artisan::call('posts:import', ['--prune' => true], $this->command?->getOutput());

        if ($exitCode !== Command::SUCCESS) {
            throw new RuntimeException('posts:import failed, see the errors above.');
        }
    }
}
