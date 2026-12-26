<?php

namespace App\Models;

use Database\Factories\AlbumFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Album extends Model
{
    /** @use HasFactory<AlbumFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'spotify_id',
        'title',
        'artists',
        'cover_url',
        'runtime_ms',
        'album_type',
        'total_tracks',
        'release_date',
        'spotify_uri',
        'genres',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'genres' => 'array',
        ];
    }

    /**
     * Get the lists that contain this album.
     */
    public function albumLists(): BelongsToMany
    {
        return $this->belongsToMany(AlbumList::class)
            ->using(AlbumListAlbum::class)
            ->withPivot('id', 'position', 'note')
            ->withTimestamps();
    }

    /**
     * Get the genres that users set for this album by hand.
     */
    public function genreOverrides(): HasMany
    {
        return $this->hasMany(AlbumGenreOverride::class);
    }

    /**
     * The genres to show in a user's lists: the ones they set by hand, or else
     * the automatic ones, which all users share.
     *
     * @return list<string>
     */
    public function genresFor(int $userId): array
    {
        return $this->genreOverrides->firstWhere('user_id', $userId)?->genres ?? $this->genres ?? [];
    }
}
