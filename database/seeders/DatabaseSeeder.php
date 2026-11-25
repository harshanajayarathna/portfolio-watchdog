<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Demo login for reviewers (password is "password", set by UserFactory).
        User::factory()->create([
            'name' => 'Demo Property Manager',
            'email' => 'demo@example.com',
        ]);

        $this->call(PortfolioSeeder::class);
    }
}
