<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesListAlbums;
use App\Http\Requests\DestroyAlbumListRequest;
use App\Http\Requests\StoreAlbumListRequest;
use App\Http\Requests\UpdateAlbumListRequest;
use App\Http\Requests\UpdateAlbumListSortRequest;
use App\Http\Requests\UpdateAlbumListViewRequest;
use App\Jobs\FetchAlbumGenres;
use App\Models\AlbumList;
use App\Models\AlbumListSlugHistory;
use App\Models\AlbumReview;
use App\Services\SpotifyService;
use App\Support\AlbumListSlugger;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AlbumListController extends Controller
{
    use ResolvesListAlbums;

    /**
     * Display the lists overview page.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $query = $request->user()
            ->albumLists()
            ->withCount('albums')
            ->with('previewAlbums')
            ->orderByRaw("CASE WHEN type IN ('system', 'reviewed') THEN 0 ELSE 1 END")
            ->orderBy('title');

        if ($request->wantsJson()) {
            $lists = $query->simplePaginate(20);

            return response()->json([
                'data' => $lists->getCollection()->map(fn ($list) => [
                    'id' => $list->id,
                    'title' => $list->title,
                    'description' => $list->description,
                    'type' => $list->type,
                    'albums_count' => $list->albums_count ?? 0,
                    'image_url' => $list->imageUrl(),
                    'preview_covers' => $list->previewAlbums->pluck('cover_url')->values()->all(),
                    'updated_label' => $this->shortRelative($list->updated_at),
                    'url' => route('lists.show', ['listSlug' => $list->slug]),
                ]),
                'next_page_url' => $lists->nextPageUrl(),
            ]);
        }

        return Inertia::render('Lists/Index', [
            'lists' => Inertia::scroll(
                fn () => $query->simplePaginate(20)->through(fn ($list) => [
                    'id' => $list->id,
                    'title' => $list->title,
                    'slug' => $list->slug,
                    'description' => $list->description,
                    'type' => $list->type,
                    'albumsCount' => $list->albums_count ?? 0,
                    'imageUrl' => $list->imageUrl(),
                    'previewCovers' => $list->previewAlbums->pluck('cover_url')->values()->all(),
                    'updatedLabel' => $this->shortRelative($list->updated_at),
                    'url' => route('lists.show', ['listSlug' => $list->slug]),
                ])
            ),
        ]);
    }

    /**
     * Compact relative-time string for catalog labels, e.g. "4H AGO", "YESTERDAY", "2D AGO".
     */
    private function shortRelative(?\DateTimeInterface $timestamp): ?string
    {
        if (! $timestamp) {
            return null;
        }

        $carbon = \Carbon\Carbon::instance($timestamp);
        $now = now();
        $minutes = (int) abs($carbon->diffInMinutes($now));

        if ($minutes < 1) {
            return 'JUST NOW';
        }
        if ($minutes < 60) {
            return $minutes.'M AGO';
        }
        $hours = (int) abs($carbon->diffInHours($now));
        if ($hours < 24) {
            return $hours.'H AGO';
        }
        $days = (int) abs($carbon->diffInDays($now));
        if ($days === 1) {
            return 'YESTERDAY';
        }
        if ($days < 7) {
            return $days.'D AGO';
        }
        if ($days < 30) {
            return ((int) floor($days / 7)).'W AGO';
        }
        if ($days < 365) {
            return ((int) floor($days / 30)).'MO AGO';
        }

        return ((int) floor($days / 365)).'Y AGO';
    }

    /**
     * Display the list detail page. The route binds {listSlug} to an AlbumList
     * via App\Providers\AppServiceProvider::bindListSlug (per-user lookup,
     * 301 from history-slug to current, 404 otherwise).
     */
    public function show(Request $request, AlbumList $listSlug): Response|JsonResponse
    {
        $albumList = $listSlug;

        abort_unless($albumList->user_id === $request->user()->id, 403);

        [$sort, $direction] = $this->resolveSort($albumList);
        $release = $this->resolveReleaseFilter($request, $albumList);

        if ($request->wantsJson()) {
            $albums = $this->sortedAlbums($albumList, $sort, $direction, $release);
            $reviews = $this->reviewsFor($request, $albumList, $albums->getCollection()->pluck('id'));

            return response()->json([
                'data' => $albums->getCollection()->map(fn ($album) => [
                    'id' => $album->id,
                    'spotify_id' => $album->spotify_id,
                    'title' => $album->title,
                    'artists' => $album->artists,
                    'cover_url' => $album->cover_url,
                    'runtime_ms' => $album->runtime_ms,
                    'album_type' => $album->album_type,
                    'total_tracks' => $album->total_tracks,
                    'release_date' => $album->release_date,
                    'spotify_uri' => $album->spotify_uri,
                    'genres' => $album->genres ?? [],
                    'note' => $album->pivot->note,
                    ...$this->reviewPayloadFor($albumList, $reviews, $album->id),
                ]),
                'next_page_url' => $albums->nextPageUrl(),
            ]);
        }

        return Inertia::render('Lists/Show', [
            'list' => [
                'id' => $albumList->id,
                'title' => $albumList->title,
                'description' => $albumList->description,
                'type' => $albumList->type,
                'imageUrl' => $albumList->imageUrl(),
                'mode' => $albumList->mode->value,
                'viewMode' => $albumList->view_mode?->value,
                'showScores' => $albumList->showsScores(),
                'autoAddReleaseYear' => $albumList->auto_add_release_year,
                'isShared' => $albumList->isShared(),
                'shareUrl' => $albumList->shareUrl(),
                ...$this->listTotals($albumList, $release),
            ],
            'sort' => $sort->value,
            'direction' => $direction,
            'release' => $release,
            'currentYear' => now()->year,
            'albums' => Inertia::scroll(function () use ($request, $albumList, $sort, $direction, $release) {
                $paginator = $this->sortedAlbums($albumList, $sort, $direction, $release);
                $reviews = $this->reviewsFor($request, $albumList, $paginator->getCollection()->pluck('id'));

                return $paginator->through(fn ($album) => [
                    'id' => $album->id,
                    'spotifyId' => $album->spotify_id,
                    'title' => $album->title,
                    'artists' => $album->artists,
                    'coverUrl' => $album->cover_url,
                    'runtimeMs' => $album->runtime_ms,
                    'albumType' => $album->album_type,
                    'totalTracks' => $album->total_tracks,
                    'releaseDate' => $album->release_date,
                    'spotifyUri' => $album->spotify_uri,
                    'genres' => $album->genres ?? [],
                    'note' => $album->pivot->note,
                    ...$this->reviewPayloadFor($albumList, $reviews, $album->id),
                ]);
            }),
        ]);
    }

    /**
     * Update the list's stored sort setting, keeping any active release filter.
     */
    public function updateSort(UpdateAlbumListSortRequest $request, AlbumList $albumList): RedirectResponse
    {
        $albumList->update($request->validated());

        return to_route('lists.show', array_filter([
            'listSlug' => $albumList->slug,
            'release' => $this->resolveReleaseFilter($request, $albumList),
        ]));
    }

    /**
     * Set the view the share page opens with, chosen in the share dialog.
     * It changes nothing in the list itself, so the list's updated time stays put.
     */
    public function updateView(UpdateAlbumListViewRequest $request, AlbumList $albumList): HttpResponse
    {
        AlbumList::withoutTimestamps(fn () => $albumList->update($request->validated()));

        return response()->noContent();
    }

    /**
     * Load the user's reviews keyed by album id for the given album ids, but only when the list shows scores.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $albumIds
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\AlbumReview>
     */
    private function reviewsFor(Request $request, AlbumList $albumList, $albumIds)
    {
        if (! $albumList->showsScores() || $albumIds->isEmpty()) {
            return new EloquentCollection;
        }

        return $request->user()
            ->reviews()
            ->whereIn('album_id', $albumIds)
            ->get()
            ->keyBy('album_id');
    }

    /**
     * Build the rating/review payload fragment for an album row.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, \App\Models\AlbumReview>  $reviews
     * @return array<string, float|string|null>
     */
    private function reviewPayloadFor(AlbumList $albumList, $reviews, int $albumId): array
    {
        if (! $albumList->showsScores()) {
            return [];
        }

        $review = $reviews->get($albumId);

        return [
            'rating' => $review ? (float) $review->rating : null,
            'review' => $review?->review,
        ];
    }

    /**
     * Append the owner's already reviewed albums from the list's auto-add
     * release year to the bottom of the list, oldest review first, skipping
     * albums the list already holds and albums the owner removed by hand.
     */
    private function catchUpAutoAddList(AlbumList $albumList): void
    {
        $albumIds = AlbumReview::query()
            ->join('albums', 'albums.id', '=', 'album_reviews.album_id')
            ->where('album_reviews.user_id', $albumList->user_id)
            ->whereRaw('substr(albums.release_date, 1, 4) = ?', [(string) $albumList->auto_add_release_year])
            ->whereNotIn('album_reviews.album_id', $albumList->albums()->pluck('albums.id'))
            ->whereNotIn('album_reviews.album_id', $albumList->autoAddExclusions()->pluck('albums.id'))
            ->orderBy('album_reviews.created_at')
            ->orderBy('album_reviews.id')
            ->pluck('album_reviews.album_id');

        $position = $albumList->albums()->max('album_album_list.position') ?? 0;

        foreach ($albumIds as $albumId) {
            $albumList->albums()->attach($albumId, ['position' => ++$position, 'auto_added' => true]);
        }
    }

    /**
     * Search user's lists for autocomplete.
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['required', 'string', 'min:1'],
            'exclude' => ['nullable', 'integer'],
            'exclude_reviewed' => ['nullable', 'boolean'],
        ]);

        $query = $request->input('q');
        $exclude = $request->input('exclude');

        $lists = $request->user()
            ->albumLists()
            ->whereRaw('LOWER(title) LIKE ?', ['%'.mb_strtolower($query).'%'])
            ->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))
            ->when($request->boolean('exclude_reviewed'), fn ($q) => $q->where('type', '!=', 'reviewed'))
            ->orderByRaw("CASE WHEN type IN ('system', 'reviewed') THEN 0 ELSE 1 END")
            ->orderBy('title')
            ->limit(5)
            ->get(['id', 'title', 'type']);

        return response()->json([
            'data' => $lists->map(fn ($list) => [
                'id' => $list->id,
                'title' => $list->title,
                'type' => $list->type,
            ]),
        ]);
    }

    /**
     * Store a newly created custom list.
     */
    public function store(StoreAlbumListRequest $request, AlbumListSlugger $slugger): RedirectResponse
    {
        $user = $request->user();
        $base = $slugger->base($request->validated('title'));
        $force = $request->boolean('force_slug');

        $resolution = $slugger->resolveForUser($user, $base, ignoreListId: null, force: $force);

        if ($resolution['conflict'] !== null) {
            abort(response()->json([
                'error' => 'slug_history_conflict',
                'conflicting_slug' => $resolution['conflict']['slug'],
                'previous_owner_title' => $resolution['conflict']['previous_owner_title'],
                'suggested_alternative' => $resolution['conflict']['suggested_alternative'],
            ], 422));
        }

        $user->albumLists()->create([
            'title' => $request->validated('title'),
            'slug' => $resolution['slug'],
            'description' => $request->validated('description'),
            'type' => 'custom',
        ]);

        if ($force) {
            $slugger->purgeHistoryFor($user, $resolution['slug']);
        }

        return redirect()->route('lists.index');
    }

    /**
     * Update the specified custom list.
     *
     * The redirect uses 303 See Other so browsers re-issue the follow-up
     * request as a GET. A plain 302 makes them repeat the PUT against the
     * slug URL, which has no matching route.
     */
    public function update(UpdateAlbumListRequest $request, AlbumList $albumList, AlbumListSlugger $slugger): RedirectResponse
    {
        $user = $request->user();
        $base = $slugger->base($request->validated('title'));
        $force = $request->boolean('force_slug');

        $resolution = $slugger->resolveForUser($user, $base, ignoreListId: $albumList->id, force: $force);

        if ($resolution['conflict'] !== null) {
            abort(response()->json([
                'error' => 'slug_history_conflict',
                'conflicting_slug' => $resolution['conflict']['slug'],
                'previous_owner_title' => $resolution['conflict']['previous_owner_title'],
                'suggested_alternative' => $resolution['conflict']['suggested_alternative'],
            ], 422));
        }

        $data = [
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
        ];

        if ($request->has('show_scores')) {
            $data['show_scores'] = $request->boolean('show_scores');
        }

        if ($request->has('auto_add_release_year')) {
            $data['auto_add_release_year'] = $request->validated('auto_add_release_year');
        }

        $oldSlug = $albumList->slug;
        $newSlug = $resolution['slug'];

        DB::transaction(function () use ($albumList, $user, $data, $oldSlug, $newSlug, $force, $slugger): void {
            if ($newSlug !== $oldSlug) {
                AlbumListSlugHistory::query()->create([
                    'album_list_id' => $albumList->id,
                    'user_id' => $user->id,
                    'slug' => $oldSlug,
                    'created_at' => now(),
                ]);

                $data['slug'] = $newSlug;
            }

            $previousAutoAddYear = $albumList->auto_add_release_year;

            $albumList->update($data);

            if ($albumList->auto_add_release_year !== null && $albumList->auto_add_release_year !== $previousAutoAddYear) {
                $this->catchUpAutoAddList($albumList);
            }

            if ($force) {
                $slugger->purgeHistoryFor($user, $newSlug);
            }
        });

        return redirect()->route('lists.show', ['listSlug' => $albumList->slug], 303);
    }

    /**
     * Refresh album data from external APIs for the given list.
     */
    public function refresh(Request $request, AlbumList $albumList): RedirectResponse
    {
        abort_unless($albumList->user_id === $request->user()->id, 403);

        $albums = $albumList->albums()->get();

        if ($albums->isNotEmpty()) {
            $spotify = (new SpotifyService($request->user()))->bypassCache();

            foreach ($albums as $album) {
                $freshData = $spotify->getAlbum($album->spotify_id);

                if ($freshData) {
                    $album->update(Arr::except($freshData, 'genres'));
                    FetchAlbumGenres::dispatch($album, bypassCache: true);
                }
            }
        }

        return redirect()->route('lists.show', ['listSlug' => $albumList->slug]);
    }

    /**
     * Delete the specified custom list.
     */
    public function destroy(DestroyAlbumListRequest $request, AlbumList $albumList): RedirectResponse
    {
        $albumList->delete();

        return redirect()->route('lists.index');
    }
}
