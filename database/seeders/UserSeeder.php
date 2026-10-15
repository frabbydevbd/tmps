<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::updateOrCreate([
            'role_id' => 1,
            'name' => "System admin",
            'email' => "jaker.cit.bd@gmail.com",
            'username' => 10860,
            'password' => Hash::make('jaker'),
        ]);

        DB::table('oauth_clients')->insert(
            [
                "id" => '019be9f9-94e0-70ad-8f91-c420f5e35f29',
                "name" => "user",
                "secret" => "$2y$12$4qsIQXieu0g5.0xLMdrZuuGsk7q4SuN9zFC4Nz4lJUCGHg3rPVKZW",
                "provider" => 'users',
                'redirect_uris' => json_encode([]),
                'grant_types' => json_encode(['personal_access']),
                "revoked" => "0",
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now()
            ]
        );
    }
}
