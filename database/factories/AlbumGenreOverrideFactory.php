<?php

namespace Database\Factories;

use App\Models\Album;
use App\Models\AlbumGenreOverride;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlbumGenreOverride>
 */
class AlbumGenreOverrideFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'album_id' => Album::factory(),
            'genres' => ['emo'],
        ];
    }
}
