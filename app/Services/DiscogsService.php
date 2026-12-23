<?php

namespace App\Services;

use App\Models\Album;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DiscogsService
{
    private const string BASE_URL = 'https://api.discogs.com';

    private const int STYLES_CACHE_TTL = 2592000; // 30 days

    /**
     * Matches endings such as "(Super Deluxe)", "[2011 Remaster]" and " - Expanded Edition".
     */
    private const string EDITION_SUFFIX = '/(\s*[(\[][^()\[\]]*\b(deluxe|remaster(ed)?|expanded|anniversary|bonus|edition)\b[^()\[\]]*[)\]]|\s+[-–]\s+[^-–()\[\]]*\b(deluxe|remaster(ed)?|expanded|anniversary|bonus|edition)\b[^-–()\[\]]*)+$/iu';

    private static ?float $lastRequestTime = null;

    private bool $shouldBypassCache = false;

    /**
     * Bypass the cache for the next request.
     */
    public function bypassCache(): static
    {
        $this->shouldBypassCache = true;

        return $this;
    }

    /**
     * Get the Discogs styles of an album, in lowercase.
     *
     * Records with a single version have no master on Discogs, so those are
     * looked up as a release instead.
     *
     * @return list<string>
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function getAlbumStyles(Album $album): array
    {
        $cacheKey = 'discogs_styles:'.$album->spotify_id;

        if ($this->shouldBypassCache) {
            Cache::forget($cacheKey);
        } elseif (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $styles = $this->searchStyles($album, 'master') ?: $this->searchStyles($album, 'release');

        Cache::put($cacheKey, $styles, self::STYLES_CACHE_TTL);

        return $styles;
    }

    /**
     * Search Discogs and get the styles of the result that fits the album best.
     *
     * The search also returns singles, live videos and records by others, so only
     * results with the same artist and title count. Among those, the right format
     * goes first, then the right year, then the order Discogs gave them.
     *
     * @return list<string>
     */
    private function searchStyles(Album $album, string $type): array
    {
        $isAlbum = $album->album_type !== 'single';
        $year = substr((string) $album->release_date, 0, 4);

        $response = $this->get('/database/search', [
            'type' => $type,
            'q' => $this->firstArtist($album).' '.$this->withoutEdition($album->title),
            'per_page' => 50,
        ]);

        $match = collect($response->json('results', []))
            ->filter(fn (array $result) => ! empty($result['style'])
                && $this->isSameRecord($result['title'], $album))
            ->sortByDesc(fn (array $result) => [
                in_array('Album', $result['format'] ?? [], true) === $isAlbum,
                (string) ($result['year'] ?? '') === $year,
            ])
            ->first();

        return array_map(Str::lower(...), $match['style'] ?? []);
    }

    /**
     * Whether a Discogs result title, such as "Adele (3) - 25", is by the artist and has the title.
     *
     * Discogs separates names in different languages with "=", such as
     * "Utada Hikaru = 宇多田ヒカル* - First Love", and any of them may match.
     */
    private function isSameRecord(string $resultTitle, Album $album): bool
    {
        [$resultArtist, $resultName] = array_pad(explode(' - ', $resultTitle, 2), 2, '');

        $title = $this->normalize($this->withoutEdition($album->title));
        $artists = [$this->normalize($album->artists), $this->normalize($this->firstArtist($album))];

        return collect(explode(' = ', $resultName))
            ->contains(fn (string $name) => $this->normalize($this->withoutEdition($name)) === $title)
            && array_intersect($this->creditedNames($resultArtist), $artists) !== [];
    }

    /**
     * Get the full artist credit of a Discogs result and each artist in it, normalized.
     *
     * Only whole names count, so that "James Taylor" is not taken for "James".
     *
     * @return list<string>
     */
    private function creditedNames(string $credit): array
    {
        $credit = preg_replace('/\s\(\d+\)|\*/', '', $credit);

        return collect(explode(' = ', $credit))
            ->flatMap(fn (string $name) => [$name, ...preg_split('~,\s|\s(?:/|&|\+|and|feat\.?|featuring|with)\s~iu', $name)])
            ->map($this->normalize(...))
            ->all();
    }

    /**
     * Get the first artist of an album. Names such as "10,000 Maniacs" have a comma without a space.
     */
    private function firstArtist(Album $album): string
    {
        return Str::before($album->artists, ', ');
    }

    /**
     * Drop the edition from a title, because Discogs lists every edition under the original title.
     */
    private function withoutEdition(string $title): string
    {
        return preg_replace(self::EDITION_SUFFIX, '', $title) ?: $title;
    }

    /**
     * Ignore case, accents and punctuation, except in text that has nothing else, such as "( )".
     *
     * Letters without a Latin spelling, such as Japanese ones, are kept as they are.
     */
    private function normalize(string $value): string
    {
        $latin = preg_replace_callback('/\p{L}/u', fn (array $letter) => Str::ascii($letter[0]) ?: $letter[0], $value);

        return Str::slug(preg_replace('/\s[&+]\s/', ' and ', $latin), language: null) ?: Str::lower(Str::squish($value));
    }

    /**
     * Make a rate-limited GET request to the Discogs API, throwing when it fails.
     *
     * Discogs allows 60 authenticated requests per minute.
     */
    private function get(string $endpoint, array $query = []): Response
    {
        if (self::$lastRequestTime !== null && ! app()->runningUnitTests()) {
            $elapsed = microtime(true) - self::$lastRequestTime;

            if ($elapsed < 1.0) {
                usleep((int) ((1.0 - $elapsed) * 1_000_000));
            }
        }

        self::$lastRequestTime = microtime(true);

        return Http::withHeaders([
            'User-Agent' => config('app.name').'/1.0',
            'Authorization' => 'Discogs token='.config('services.discogs.token'),
        ])->acceptJson()->get(self::BASE_URL.$endpoint, $query)->throw();
    }
}
