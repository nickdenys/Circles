<?php

use App\Mcp\Servers\AlbumListServer;
use App\Mcp\Tools\SetAlbumGenres;
use App\Models\Album;
use App\Models\AlbumList;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->album = Album::factory()->create(['spotify_id' => 'album1', 'genres' => ['pop']]);
});

test('it replaces the genres of an album in one of the user\'s lists', function () {
    AlbumList::factory()->create(['user_id' => $this->user->id])
        ->albums()->attach($this->album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, [
            'spotify_id' => 'album1',
            'genres' => [' Indie  Rock ', 'emo', 'indie rock'],
        ])
        ->assertOk()
        ->assertSee('indie rock, emo');

    $this->album->refresh();
    expect($this->album->genres)->toBe(['indie rock', 'emo']);
    expect($this->album->has_manual_genres)->toBeTrue();
});

test('an empty array clears the genres and allows automatic lookups again', function () {
    $this->album->update(['has_manual_genres' => true]);
    AlbumList::factory()->create(['user_id' => $this->user->id])
        ->albums()->attach($this->album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, ['spotify_id' => 'album1', 'genres' => []])
        ->assertOk();

    $this->album->refresh();
    expect($this->album->genres)->toBe([]);
    expect($this->album->has_manual_genres)->toBeFalse();
});

test('it cannot change an album that is only in another user\'s list', function () {
    AlbumList::factory()->create(['user_id' => User::factory()->create()->id])
        ->albums()->attach($this->album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, ['spotify_id' => 'album1', 'genres' => ['emo']])
        ->assertHasErrors(['Album not found in any of your lists.']);

    expect($this->album->refresh()->genres)->toBe(['pop']);
});
