<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sso_id' => (string) fake()->unique()->numberBetween(1, 99999),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'division' => 'Direksi',
            'role' => 'Direktur',
            'ttd_versi' => 'contoh',
            'permissions' => ['dashboard.view'],
            'email_verified_at' => now(),
        ];
    }

    /** @param  list<string>  $permissions */
    public function denganIzin(array $permissions): static
    {
        return $this->state(fn () => ['permissions' => $permissions]);
    }

    /** User yang belum mengunggah tanda tangan (baru pertama login). */
    public function belumLengkapiProfil(): static
    {
        return $this->state(fn () => ['ttd_versi' => null]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => ['role' => 'Super Admin', 'permissions' => [User::SEMUA_AKSES]]);
    }
}
