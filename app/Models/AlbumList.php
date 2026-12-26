<?php

namespace App\Models;

use App\Enums\AlbumListMode;
use App\Enums\AlbumListView;
use Database\Factories\AlbumListFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AlbumList extends Model
{
    /** @use HasFactory<AlbumListFactory> */
    use HasFactory;

    public const LISTEN_LATER_DESCRIPTION = 'The on-deck pile — albums flagged for a proper first listen, nothing rated yet.';

    public const REVIEWED_DESCRIPTION = "Everything you've sat with and scored. The settled record of your taste.";

    public const LISTEN_LATER_SLUG = 'listen-later';

    public const REVIEWED_SLUG = 'reviewed';

    public const IMAGE_DISK = 'public';

    /**
     * Remove the uploaded cover image along with the list.
     */
    protected static function booted(): void
    {
        static::deleted(function (AlbumList $albumList): void {
            if ($albumList->image_path) {
                Storage::disk(self::IMAGE_DISK)->delete($albumList->image_path);
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'title',
        'slug',
        'description',
        'type',
        'mode',
        'sort',
        'direction',
        'view_mode',
        'show_scores',
        'auto_add_release_year',
        'share_hash',
        'shared_at',
    ];

    /**
     * Get the attribute casts for the model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => AlbumListMode::class,
            'view_mode' => AlbumListView::class,
            'show_scores' => 'boolean',
            'auto_add_release_year' => 'integer',
            'shared_at' => 'datetime',
        ];
    }

    /**
     * Route-bound lookups use the per-user slug. Action routes that still need
     * id binding declare {albumList:id} explicitly.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Determine if the list is a system list.
     */
    public function isSystem(): bool
    {
        return $this->type === 'system';
    }

    /**
     * Determine if the list is the auto-managed Reviewed list.
     */
    public function isReviewed(): bool
    {
        return $this->type === 'reviewed';
    }

    /**
     * Determine if the list shows the owner's review scores: always on the
     * Reviewed list, and on other lists once the owner switches it on.
     */
    public function showsScores(): bool
    {
        return $this->isReviewed() || $this->show_scores;
    }

    /**
     * Determine if the list is locked against deletion or title/description edits.
     */
    public function isLocked(): bool
    {
        return $this->isSystem() || $this->isReviewed();
    }

    /**
     * Determine if the list is reachable through its public share link.
     */
    public function isShared(): bool
    {
        return $this->shared_at !== null;
    }

    /**
     * Open the list up to anyone holding its share link.
     *
     * The hash is minted once and kept until the owner replaces it, so a link
     * that has been handed out keeps working even if sharing is switched off
     * and on again.
     */
    public function share(): void
    {
        $this->forceFill([
            'share_hash' => $this->share_hash ?? Str::random(32),
            'shared_at' => $this->shared_at ?? now(),
        ])->save();
    }

    /**
     * Give the list a new share link. The old one stops working for good.
     */
    public function replaceShareLink(): void
    {
        $this->forceFill(['share_hash' => Str::random(32)])->save();
    }

    /**
     * Withdraw the list from public view, keeping its hash for a later re-share.
     */
    public function unshare(): void
    {
        $this->forceFill(['shared_at' => null])->save();
    }

    /**
     * The public share link, once the list has a hash to build it from.
     */
    public function shareUrl(): ?string
    {
        return $this->share_hash
            ? route('lists.shared', ['shareHash' => $this->share_hash])
            : null;
    }

    /**
     * Swap the uploaded cover image, or clear it with null so the list shows
     * its album covers again. The previous file is removed from the disk.
     */
    public function replaceImage(?UploadedFile $image): void
    {
        $previous = $this->image_path;

        $this->forceFill([
            'image_path' => $image?->store('list-images', self::IMAGE_DISK),
        ])->save();

        if ($previous) {
            Storage::disk(self::IMAGE_DISK)->delete($previous);
        }
    }

    /**
     * Public URL of the uploaded cover image, or null when the list uses its album covers.
     */
    public function imageUrl(): ?string
    {
        return $this->image_path
            ? Storage::disk(self::IMAGE_DISK)->url($this->image_path)
            : null;
    }

    /**
     * Width in pixels of the uploaded cover image, which is always square, or
     * null when there is none or its file cannot be read.
     */
    public function imageSize(): ?int
    {
        $contents = $this->image_path
            ? Storage::disk(self::IMAGE_DISK)->get($this->image_path)
            : null;

        return $contents ? (@getimagesizefromstring($contents)[0] ?? null) : null;
    }

    /**
     * Get the albums in this list.
     */
    public function albums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class)
            ->using(AlbumListAlbum::class)
            ->withPivot('id', 'position', 'note', 'auto_added')
            ->withTimestamps()
            ->orderBy('position');
    }

    /**
     * Albums the owner removed by hand, which auto-add must never put back.
     */
    public function autoAddExclusions(): BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'album_list_auto_add_exclusions')->withTimestamps();
    }

    /**
     * Remember that the owner took an album off this list by hand, so a later
     * auto-add catch-up leaves it out. Only custom lists can auto-add.
     */
    public function recordManualRemoval(int $albumId): void
    {
        if ($this->type === 'custom') {
            $this->autoAddExclusions()->syncWithoutDetaching([$albumId]);
        }
    }

    /**
     * The four most recently added albums, used for list cover previews.
     */
    public function previewAlbums(): BelongsToMany
    {
        return $this->albums()
            ->reorder('album_album_list.created_at', 'desc')
            ->orderByDesc('album_album_list.id')
            ->limit(4);
    }

    /**
     * Get the user that owns the list.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * History of slugs this list used to have; each is reachable via 301.
     */
    public function previousSlugs(): HasMany
    {
        return $this->hasMany(AlbumListSlugHistory::class);
    }
}
