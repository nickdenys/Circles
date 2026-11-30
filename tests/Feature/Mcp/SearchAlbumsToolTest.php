<?php

use App\Mcp\Servers\AlbumListServer;
use App\Mcp\Tools\SearchAlbums;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('it returns search results from spotify', function () {
    Http::fake([
        'api.spotify.com/v1/search*' => Http::response([
            'albums' => [
                'items' => [
                    [
                        'id' => '4aawyAB9vmqN3uQ7FjRGTy',
                        'name' => 'Global Warming',
                        'artists' => [['name' => 'Pitbull']],
                        'release_date' => '2012-11-16',
                        'images' => [['url' => 'https://i.scdn.co/image/test', 'height' => 640, 'width' => 640]],
                        'uri' => 'spotify:album:4aawyAB9vmqN3uQ7FjRGTy',
                    ],
                    [
                        'id' => '5ht7ItJgpBH7W6vJ5BqpPr',
                        'name' => 'Thriller',
                        'artists' => [['name' => 'Michael Jackson']],
                        'release_date' => '1982',
                        'images' => [['url' => 'https://i.scdn.co/image/thriller', 'height' => 640, 'width' => 640]],
                        'uri' => 'spotify:album:5ht7ItJgpBH7W6vJ5BqpPr',
                    ],
                ],
            ],
        ]),
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchAlbums::class, ['query' => 'global warming'])
        ->assertOk()
        ->assertSee('Global Warming')
        ->assertSee('Thriller')
        ->assertSee('"year":"2012"')
        ->assertSee('"year":"1982"');
});

test('it returns a null year when spotify omits the release date', function () {
    Http::fake([
        'api.spotify.com/v1/search*' => Http::response([
            'albums' => [
                'items' => [
                    [
                        'id' => '4aawyAB9vmqN3uQ7FjRGTy',
                        'name' => 'Global Warming',
                        'artists' => [['name' => 'Pitbull']],
                        'images' => [],
                        'uri' => 'spotify:album:4aawyAB9vmqN3uQ7FjRGTy',
                    ],
                ],
            ],
        ]),
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchAlbums::class, ['query' => 'global warming'])
        ->assertOk()
        ->assertSee('"year":null');
});

test('it returns empty array when no match found', function () {
    Http::fake([
        'api.spotify.com/v1/search*' => Http::response([
            'albums' => ['items' => []],
        ]),
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(SearchAlbums::class, ['query' => 'nonexistentalbumasdf'])
        ->assertOk()
        ->assertDontSee('Global Warming');
});

test('it validates query is required', function () {
    AlbumListServer::actingAs($this->user)
        ->tool(SearchAlbums::class, [])
        ->assertHasErrors(['query']);
});

test('it surfaces a reconnect message when the spotify refresh token is invalid', function () {
    $user = User::factory()->withExpiredToken()->create();

    Http::fake([
        'accounts.spotify.com/api/token' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    AlbumListServer::actingAs($user)
        ->tool(SearchAlbums::class, ['query' => 'doesnt matter'])
        ->assertSee('Your Spotify connection has expired')
        ->assertSee('/auth/spotify/reconnect');
});

test('it surfaces a try again message when spotify is temporarily unavailable', function () {
    $user = User::factory()->withExpiredToken()->create();

    Http::fake([
        'accounts.spotify.com/api/token' => Http::response(['error' => 'server_error'], 500),
    ]);

    AlbumListServer::actingAs($user)
        ->tool(SearchAlbums::class, ['query' => 'doesnt matter'])
        ->assertSee('Spotify is temporarily unavailable');
});
