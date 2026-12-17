<?php

namespace App\Http\Controllers;

use App\Enums\AlbumListMode;
use App\Http\Requests\StoreAlbumReviewRequest;
use App\Models\Album;
use App\Models\AlbumList;
use App\Models\AlbumListAlbum;
use App\Models\AlbumReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlbumReviewController extends Controller
{
    /**
     * Store a rating + review for the given album. Reviewing from a listening
     * list routes the album into the user's Reviewed list; from the Reviewed
     * list or another list, such as a best-of list, it edits the review in place.
     */
    public function store(StoreAlbumReviewRequest $request, AlbumList $albumList, Album $album): JsonResponse
    {
        $user = $request->user();
        $movesToReviewed = ! $albumList->isReviewed() && $albumList->mode === AlbumListMode::Listening;

        $reviewedList = DB::transaction(function () use ($request, $user, $albumList, $album, $movesToReviewed): AlbumList {
            $attributes = [
                'rating' => $request->validated('rating'),
                'review' => $request->validated('review'),
            ];

            if ($movesToReviewed) {
                $sourcePivot = AlbumListAlbum::query()
                    ->where('album_list_id', $albumList->id)
                    ->where('album_id', $album->id)
                    ->first();

                if ($sourcePivot) {
                    $attributes['source_album_list_id'] = $albumList->id;
                    $attributes['source_position'] = $sourcePivot->position;
                    $attributes['source_created_at'] = $sourcePivot->created_at;
                }
            }

            $review = AlbumReview::query()->updateOrCreate(
                ['user_id' => $user->id, 'album_id' => $album->id],
                $attributes,
            );

            if ($review->wasRecentlyCreated) {
                $this->autoAddListsFor($user, $album)->each(function (AlbumList $list) use ($album): void {
                    if ($list->albums()->where('album_id', $album->id)->exists()
                        || $list->autoAddExclusions()->where('album_id', $album->id)->exists()) {
                        return;
                    }

                    $maxPosition = $list->albums()->max('album_album_list.position') ?? 0;

                    $list->albums()->attach($album->id, ['position' => $maxPosition + 1, 'auto_added' => true]);
                });
            }

            $reviewedList = $user->reviewedList()->firstOrFail();

            if ($movesToReviewed) {
                $albumList->albums()->detach($album->id);

                if (! $reviewedList->albums()->where('album_id', $album->id)->exists()) {
                    $maxPosition = $reviewedList->albums()->max('album_album_list.position') ?? 0;

                    $reviewedList->albums()->attach($album->id, [
                        'position' => $maxPosition + 1,
                    ]);
                }
            }

            return $reviewedList;
        });

        return response()->json([
            'rating' => (float) $request->validated('rating'),
            'review' => $request->validated('review'),
            'reviewedListId' => $reviewedList->id,
            'reviewedListSlug' => $reviewedList->slug,
            'movedToReviewed' => $movesToReviewed,
        ]);
    }

    /**
     * The owner's lists that collect reviewed releases from the album's release year.
     *
     * A new review appends the album to these lists, unless the owner removed
     * it by hand before, and deleting the review takes it off them again when
     * it was added automatically. Edits to an existing review touch neither, so a
     * list's ranking stays as the owner left it.
     *
     * @return EloquentCollection<int, AlbumList>
     */
    private function autoAddListsFor(User $user, Album $album): EloquentCollection
    {
        $releaseYear = (int) substr((string) $album->release_date, 0, 4);

        if ($releaseYear === 0) {
            return new EloquentCollection;
        }

        return $user->albumLists()
            ->where('type', 'custom')
            ->where('auto_add_release_year', $releaseYear)
            ->get();
    }

    /**
     * Delete the review for the given album and move it back to the user's library.
     *
     * Without `restore_to_source`, the album lands at the end of Listen Later. With
     * `restore_to_source`, the album is placed back into the list and position it
     * came from (recorded when the review was first created); existing albums at or
     * after that position shift one step to make room. Falls back to Listen Later if
     * the source list no longer exists. The album also leaves every list that
     * added it automatically; copies the owner placed by hand stay.
     */
    public function destroy(Request $request, AlbumList $albumList, Album $album): JsonResponse
    {
        $user = $request->user();

        abort_unless($albumList->user_id === $user->id, 403);
        abort_unless($albumList->isReviewed(), 403);
        abort_unless($albumList->albums()->where('album_id', $album->id)->exists(), 404);

        $review = AlbumReview::query()
            ->where('user_id', $user->id)
            ->where('album_id', $album->id)
            ->first();

        abort_unless($review, 404);

        $restoreToSource = $request->boolean('restore_to_source');

        $targetList = DB::transaction(function () use ($user, $albumList, $album, $review, $restoreToSource): AlbumList {
            $targetList = null;
            $targetPosition = null;

            if ($restoreToSource && $review->source_album_list_id !== null) {
                $candidate = AlbumList::query()
                    ->where('id', $review->source_album_list_id)
                    ->where('user_id', $user->id)
                    ->first();

                if ($candidate) {
                    $targetList = $candidate;
                    $targetPosition = $review->source_position;
                }
            }

            if ($targetList === null) {
                $targetList = $user->listenLaterList()->firstOrFail();
            }

            $review->delete();
            $albumList->albums()->detach($album->id);

            AlbumListAlbum::query()
                ->whereIn('album_list_id', $this->autoAddListsFor($user, $album)->modelKeys())
                ->where('album_id', $album->id)
                ->where('auto_added', true)
                ->delete();

            if ($targetList->albums()->where('album_id', $album->id)->exists()) {
                return $targetList;
            }

            if ($targetPosition !== null) {
                AlbumListAlbum::query()
                    ->where('album_list_id', $targetList->id)
                    ->where('position', '>=', $targetPosition)
                    ->increment('position');

                $now = now();
                AlbumListAlbum::query()->insert([
                    'album_list_id' => $targetList->id,
                    'album_id' => $album->id,
                    'position' => $targetPosition,
                    'created_at' => $review->source_created_at ?? $now,
                    'updated_at' => $now,
                ]);
            } else {
                $maxPosition = $targetList->albums()->max('album_album_list.position') ?? 0;

                $targetList->albums()->attach($album->id, [
                    'position' => $maxPosition + 1,
                ]);
            }

            return $targetList;
        });

        $listenLaterList = $user->listenLaterList()->firstOrFail();

        return response()->json([
            'ok' => true,
            'restoredListId' => $targetList->id,
            'restoredListSlug' => $targetList->slug,
            'listenLaterListId' => $listenLaterList->id,
            'listenLaterListSlug' => $listenLaterList->slug,
        ]);
    }
}
