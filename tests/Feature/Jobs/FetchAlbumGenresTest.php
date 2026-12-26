<?php

use App\Jobs\FetchAlbumGenres;
use App\Models\Album;
use App\Models\AlbumGenreOverride;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<string>  $styles
 * @param  list<string>  $format
 * @return array<string, mixed>
 */
function discogsResult(string $title, array $styles, string $year = '2012', array $format = ['CD', 'Album']): array
{
    return ['title' => $title, 'year' => $year, 'genre' => ['Rock'], 'style' => $styles, 'format' => $format];
}

/**
 * @param  list<array<string, mixed>>  $masters
 * @param  list<array<string, mixed>>  $releases
 */
function fakeDiscogs(array $masters, array $releases = []): void
{
    Http::fake([
        'api.discogs.com/database/search?type=master*' => Http::response(['results' => $masters]),
        'api.discogs.com/database/search?type=release*' => Http::response(['results' => $releases]),
    ]);
}

test('job saves the discogs styles as lowercase genres', function () {
    config(['services.discogs.token' => 'secret-token']);

    $album = Album::factory()->create([
        'title' => 'IGOR',
        'artists' => 'Tyler, The Creator',
        'genres' => [],
    ]);

    fakeDiscogs([discogsResult('Tyler, The Creator - Igor', ['Contemporary R&B', 'Neo Soul'])]);

    (new FetchAlbumGenres($album))->handle();

    expect($album->refresh()->genres)->toBe(['contemporary r&b', 'neo soul']);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Discogs token=secret-token')
        && $request['q'] === 'Tyler IGOR');
});

test('job picks the search result that fits the album', function (array $album, array $results, array $genres) {
    $album = Album::factory()->create(['genres' => [], ...$album]);

    fakeDiscogs($results);

    (new FetchAlbumGenres($album))->handle();

    expect($album->refresh()->genres)->toBe($genres);
})->with([
    'the album before its interview video' => fn () => [
        ['title' => 'Nevermind', 'artists' => 'Nirvana', 'album_type' => 'album', 'release_date' => '2021-11-12'],
        [
            discogsResult('Nirvana - Nevermind', ['Interview'], '2004', ['DVD']),
            discogsResult('Nirvana - Nevermind Sessions', ['Noise'], '2021'),
            discogsResult('Nirvana - Nevermind', ['Grunge'], '1991'),
        ],
        ['grunge'],
    ],
    'the single before the album' => fn () => [
        ['title' => 'Little Dark Age', 'artists' => 'MGMT', 'album_type' => 'single', 'release_date' => '2018-01-01'],
        [
            discogsResult('MGMT - Little Dark Age', ['New Wave'], '2018'),
            discogsResult('MGMT - Little Dark Age', ['Electro'], '2017', ['File', 'Single']),
        ],
        ['electro'],
    ],
    'the album from the same year' => fn () => [
        ['title' => 'Weezer', 'artists' => 'Weezer', 'album_type' => 'album', 'release_date' => '2001'],
        [
            discogsResult('Weezer - Weezer', ['Ballad'], '2019'),
            discogsResult('Weezer - Weezer', ['Power Pop'], '2001'),
        ],
        ['power pop'],
    ],
    'different accents, punctuation and artist number' => fn () => [
        ['title' => 'BEYONCÉ', 'artists' => 'Beyoncé', 'album_type' => 'album', 'release_date' => '2013'],
        [discogsResult('Beyonce* (3) - Beyoncé', ['Pop Rap'], '2014')],
        ['pop rap'],
    ],
    'no record by another artist or with another title' => fn () => [
        ['title' => '25', 'artists' => 'Low', 'album_type' => 'album', 'release_date' => '2015'],
        [
            discogsResult('Slowdive - 25', ['Shoegaze'], '2015'),
            discogsResult('Low - Live 25', ['Slowcore'], '2015'),
        ],
        [],
    ],
    'no artist whose name only contains the name' => fn () => [
        ['title' => 'Greatest Hits', 'artists' => 'Prince', 'album_type' => 'album', 'release_date' => '1998'],
        [
            discogsResult('Prince Buster - Greatest Hits', ['Ska'], '1998'),
            discogsResult('Jazzy Jeff & Fresh Prince* - Greatest Hits', ['Pop Rap'], '1998'),
        ],
        [],
    ],
    'an artist credited with others' => fn () => [
        ['title' => 'Purple Rain', 'artists' => 'Prince', 'album_type' => 'album', 'release_date' => '1984'],
        [discogsResult('Prince (2) And The Revolution* - Purple Rain', ['Funk'], '1984')],
        ['funk'],
    ],
    'an artist with a comma, spelled with "and"' => fn () => [
        ['title' => 'Spirit', 'artists' => 'Earth, Wind & Fire', 'album_type' => 'album', 'release_date' => '1976'],
        [discogsResult('Earth Wind And Fire* - Spirit', ['Soul'], '1976')],
        ['soul'],
    ],
    'an artist with a comma in a number' => fn () => [
        ['title' => 'In My Tribe', 'artists' => '10,000 Maniacs', 'album_type' => 'album', 'release_date' => '1987'],
        [discogsResult('10,000 Maniacs - In My Tribe', ['Folk Rock'], '1987')],
        ['folk rock'],
    ],
    'an artist and title in two languages' => fn () => [
        ['title' => '初恋', 'artists' => '宇多田ヒカル', 'album_type' => 'album', 'release_date' => '2018'],
        [discogsResult('Utada Hikaru = 宇多田ヒカル* - Hatsukoi = 初恋', ['J-pop'], '2018')],
        ['j-pop'],
    ],
    'no other title that differs only in japanese letters' => fn () => [
        ['title' => '天才 2', 'artists' => 'Low', 'album_type' => 'album', 'release_date' => '2015'],
        [discogsResult('Low - 地獄 2', ['Slowcore'], '2015')],
        [],
    ],
]);

test('job ignores the edition in the album title', function (string $title, string $searchedTitle) {
    $album = Album::factory()->create(['title' => $title, 'artists' => 'Test Artist', 'genres' => []]);

    fakeDiscogs([discogsResult('Test Artist - '.$searchedTitle, ['Soft Rock'])]);

    (new FetchAlbumGenres($album))->handle();

    expect($album->refresh()->genres)->toBe(['soft rock']);
    Http::assertSent(fn ($request) => $request['q'] === 'Test Artist '.$searchedTitle);
})->with([
    ['Rumours (Super Deluxe)', 'Rumours'],
    ['Abbey Road [2019 Remaster]', 'Abbey Road'],
    ['Nevermind (Remastered) (30th Anniversary Edition)', 'Nevermind'],
    ['Heroes - Remastered 2017', 'Heroes'],
    ["Red (Taylor's Version) (Deluxe)", "Red (Taylor's Version)"],
    ['Weezer (Blue Album)', 'Weezer (Blue Album)'],
    ['The Deluxe Anniversary', 'The Deluxe Anniversary'],
    ['(Remastered)', '(Remastered)'],
]);

test('job keeps the current genres when discogs has no match', function () {
    $album = Album::factory()->create(['genres' => ['dream pop']]);

    fakeDiscogs([]);

    (new FetchAlbumGenres($album, bypassCache: true))->handle();

    expect($album->refresh()->genres)->toBe(['dream pop']);
});

test('job uses a release when the album has no master with styles', function () {
    $album = Album::factory()->create(['title' => 'Demo', 'artists' => 'Small Band', 'genres' => []]);

    fakeDiscogs(
        [discogsResult('Small Band - Demo', [])],
        [discogsResult('Small Band - Demo', ['Lo-Fi'])],
    );

    (new FetchAlbumGenres($album))->handle();

    expect($album->refresh()->genres)->toBe(['lo-fi']);
});

test('job bypasses cache when flag is set', function () {
    $album = Album::factory()->create(['title' => 'Test Album', 'artists' => 'Test Artist']);

    fakeDiscogs([discogsResult('Test Artist - Test Album', ['Old'])]);
    (new FetchAlbumGenres($album))->handle();

    Http::swap(new Factory);
    fakeDiscogs([discogsResult('Test Artist - Test Album', ['New'])]);

    (new FetchAlbumGenres($album))->handle();
    expect($album->refresh()->genres)->toBe(['old']);

    (new FetchAlbumGenres($album, bypassCache: true))->handle();
    expect($album->refresh()->genres)->toBe(['new']);
});

test('a failed lookup keeps the current genres and is retried', function (array $responses) {
    $album = Album::factory()->create(['title' => 'Test Album', 'artists' => 'Test Artist', 'genres' => ['old genre']]);

    Http::fake($responses);

    $job = (new FetchAlbumGenres($album))->withFakeQueueInteractions();
    $job->handle();

    $job->assertReleased(60);
    expect($album->refresh()->genres)->toBe(['old genre']);

    Http::swap(new Factory);
    fakeDiscogs([discogsResult('Test Artist - Test Album', ['New Genre'])]);

    (new FetchAlbumGenres($album))->handle();

    expect($album->refresh()->genres)->toBe(['new genre']);
})->with([
    'rate limit is reached' => fn () => [
        'api.discogs.com/*' => Http::response(['message' => 'You are making requests too quickly.'], 429),
    ],
    'release search is unavailable' => fn () => [
        'api.discogs.com/database/search?type=master*' => Http::response(['results' => []]),
        'api.discogs.com/database/search?type=release*' => Http::response([], 503),
    ],
    'connection fails' => fn () => [
        'api.discogs.com/*' => Http::failedConnection(),
    ],
]);

test('a lookup fails for good after the last attempt', function () {
    $album = Album::factory()->create();

    Http::fake(['api.discogs.com/*' => Http::response([], 503)]);

    $job = (new FetchAlbumGenres($album))->withFakeQueueInteractions();
    $job->job->attempts = $job->tries;
    $job->handle();

    $job->assertFailedWith(RequestException::class);
    $job->assertNotReleased();
});

test('job leaves manually set genres alone', function () {
    $album = Album::factory()->create(['title' => 'Test Album', 'artists' => 'Test Artist', 'genres' => []]);
    $override = AlbumGenreOverride::factory()->create(['album_id' => $album->id, 'genres' => ['emo']]);

    fakeDiscogs([discogsResult('Test Artist - Test Album', ['Dream Pop'])]);

    (new FetchAlbumGenres($album))->handle();

    expect($album->refresh()->genres)->toBe(['dream pop']);
    expect($album->genresFor($override->user_id))->toBe(['emo']);
});
