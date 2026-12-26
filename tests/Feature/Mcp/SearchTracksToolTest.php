<?php

use App\Mcp\Servers\AlbumListServer;
use App\Mcp\Tools\SearchTracks;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('it returns search results for multiple queries', function () {
    Http::fake([
        'api.spotify.com/v1/search*' => Http::response([
            'tracks' => [
                'items' => [
                    [
                        'id' => '4iV5W9uYEdYUVa79Axb7Rh',
                        'name' => 'Bohemian Rhapsody',
                        'artists' => [['name' => 'Queen']],
                        'album' => ['name' => 'A Night at the Opera'],
                        'uri' => 'spotify:track:4iV5W9uYEdYUVa79Axb7Rh',
                        'duration_ms' => 354947,
                    ],
                ],
            ],
        ]),
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => ['Bohemian Rhapsody', 'Stairway to Heaven']])
        ->assertOk()
        ->assertSee('Bohemian Rhapsody')
        ->assertSee('Queen');
});

test('it passes through spotify track uris without searching', function () {
    Http::fake();

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => ['spotify:track:4iV5W9uYEdYUVa79Axb7Rh']])
        ->assertOk()
        ->assertSee('4iV5W9uYEdYUVa79Axb7Rh');

    Http::assertNothingSent();
});

test('it passes through spotify track urls without searching', function () {
    Http::fake();

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => ['https://open.spotify.com/track/4iV5W9uYEdYUVa79Axb7Rh']])
        ->assertOk()
        ->assertSee('4iV5W9uYEdYUVa79Axb7Rh');

    Http::assertNothingSent();
});

test('it returns empty results when no match found', function () {
    Http::fake([
        'api.spotify.com/v1/search*' => Http::response([
            'tracks' => ['items' => []],
        ]),
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => ['nonexistenttrackasdf']])
        ->assertOk()
        ->assertDontSee('Bohemian Rhapsody');
});

test('it validates queries is required', function () {
    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, [])
        ->assertHasErrors(['queries']);
});

test('it validates queries must be an array', function () {
    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => 'not an array'])
        ->assertHasErrors(['queries']);
});

test('it respects custom limit', function () {
    Http::fake([
        'api.spotify.com/v1/search*' => Http::response([
            'tracks' => [
                'items' => [
                    [
                        'id' => 'track1',
                        'name' => 'Track 1',
                        'artists' => [['name' => 'Artist']],
                        'album' => ['name' => 'Album'],
                        'uri' => 'spotify:track:track1',
                        'duration_ms' => 200000,
                    ],
                ],
            ],
        ]),
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => ['test'], 'limit' => 5])
        ->assertOk()
        ->assertSee('Track 1');
});

test('it searches at most 20 queries per call', function () {
    Http::fake(['api.spotify.com/v1/search*' => Http::response(['tracks' => ['items' => []]])]);

    $queries = array_map(fn (int $number) => "track {$number}", range(1, 21));

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => $queries])
        ->assertHasErrors(['queries']);

    Http::assertNothingSent();

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => array_slice($queries, 0, 20)])
        ->assertOk();

    Http::assertSentCount(20);
});

test('it rejects a query longer than 255 characters', function () {
    Http::fake(['api.spotify.com/v1/search*' => Http::response(['tracks' => ['items' => []]])]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => ['fine', str_repeat('a', 256)]])
        ->assertHasErrors(['queries.1']);

    Http::assertNothingSent();

    AlbumListServer::actingAs($this->user)
        ->tool(SearchTracks::class, ['queries' => [str_repeat('a', 255)]])
        ->assertOk();
});
