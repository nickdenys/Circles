<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AlbumSort;
use App\Models\Album;
use App\Models\AlbumList;
use App\Models\AlbumListAlbum;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;

trait ResolvesListAlbums
{
    /**
     * Resolve the list's stored sort, falling back to manual for sorts that
     * need scores when the list does not show them.
     *
     * @return array{0: AlbumSort, 1: string}
     */
    protected function resolveSort(AlbumList $albumList): array
    {
        $sort = AlbumSort::coerce($albumList->sort);
        $direction = $albumList->direction === 'desc' ? 'desc' : 'asc';

        if ($sort->requiresReviews() && ! $albumList->showsScores()) {
            $sort = AlbumSort::Manual;
        }

        return [$sort, $direction];
    }

    /**
     * Resolve the requested release-year filter, which only the Listen Later list offers.
     *
     * @return 'current'|'older'|null
     */
    protected function resolveReleaseFilter(Request $request, AlbumList $albumList): ?string
    {
        $release = $request->input('release');

        if (! $albumList->isSystem() || ! in_array($release, ['current', 'older'], true)) {
            return null;
        }

        return $release;
    }

    /**
     * Paginate a list's albums with the list's stored sort applied, optionally
     * narrowed to releases from the current year or from earlier years.
     *
     * @param  'current'|'older'|null  $release
     */
    protected function sortedAlbums(AlbumList $albumList, AlbumSort $sort, string $direction, ?string $release = null): Paginator
    {
        $query = $albumList->albums()
            ->with(['genreOverrides' => fn ($query) => $query->where('user_id', $albumList->user_id)]);

        $this->applyReleaseFilter($query, $release);

        $sort->applyTo($query, $direction, $albumList->user_id);

        return $query->simplePaginate(20);
    }

    /**
     * Narrow an albums query to releases from the current year or from earlier years.
     *
     * @param  Builder<AlbumListAlbum>|BelongsToMany<Album, AlbumList>  $query
     * @param  'current'|'older'|null  $release
     */
    protected function applyReleaseFilter($query, ?string $release): void
    {
        $currentYear = (string) now()->year;

        $query
            ->when($release === 'current', fn ($query) => $query->whereRaw('substr(albums.release_date, 1, 4) = ?', [$currentYear]))
            ->when($release === 'older', fn ($query) => $query->whereRaw('substr(albums.release_date, 1, 4) < ?', [$currentYear]));
    }

    /**
     * Album count, summed track count and runtime across the albums filed in the
     * list, narrowed by the release filter when one is active.
     *
     * @param  'current'|'older'|null  $release
     * @return array{albumsCount: int, totalTracks: int, totalRuntimeMs: int}
     */
    protected function listTotals(AlbumList $albumList, ?string $release = null): array
    {
        $query = AlbumListAlbum::query()
            ->join('albums', 'albums.id', '=', 'album_album_list.album_id')
            ->where('album_album_list.album_list_id', $albumList->id);

        $this->applyReleaseFilter($query, $release);

        $totals = $query
            ->selectRaw('COUNT(*) as albums_count, COALESCE(SUM(albums.total_tracks), 0) as total_tracks, COALESCE(SUM(albums.runtime_ms), 0) as runtime_ms')
            ->first();

        return [
            'albumsCount' => (int) $totals->albums_count,
            'totalTracks' => (int) $totals->total_tracks,
            'totalRuntimeMs' => (int) $totals->runtime_ms,
        ];
    }
}
