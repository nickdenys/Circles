<?php

use App\Mcp\Servers\AlbumListServer;
use App\Mcp\Tools\GetListAlbums;
use App\Mcp\Tools\SetAlbumGenres;
use App\Models\Album;
use App\Models\AlbumGenreOverride;
use App\Models\AlbumList;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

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

    expect($this->album->fresh()->genresFor($this->user->id))->toBe(['indie rock', 'emo']);
});

test('setting genres again replaces the earlier ones', function () {
    AlbumGenreOverride::factory()->create(['user_id' => $this->user->id, 'album_id' => $this->album->id, 'genres' => ['emo']]);
    AlbumList::factory()->create(['user_id' => $this->user->id])
        ->albums()->attach($this->album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, ['spotify_id' => 'album1', 'genres' => ['shoegaze']])
        ->assertOk();

    expect($this->album->fresh()->genresFor($this->user->id))->toBe(['shoegaze']);
});

test('genres set by one user never reach another user', function () {
    $other = User::factory()->create();

    foreach ([$this->user, $other] as $user) {
        $user->listenLaterList->albums()->attach($this->album->id, ['position' => 1]);
        $user->listenLaterList->share();
    }

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, ['spotify_id' => 'album1', 'genres' => ['my own genre']])
        ->assertOk();

    foreach ([[$this->user, 'my own genre'], [$other, 'pop']] as [$user, $genre]) {
        AlbumListServer::actingAs($user)
            ->tool(GetListAlbums::class, ['list' => 'Listen Later'])
            ->assertOk()
            ->assertSee('"genres":["'.$genre.'"]');

        $this->actingAs($user)->get(route('lists.show', ['listSlug' => 'listen-later']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('albums.data.0.genres', [$genre]));

        $this->actingAs($user)->getJson(route('lists.show', ['listSlug' => 'listen-later']))
            ->assertJsonPath('data.0.genres', [$genre]);
    }

    // Each share page shows its owner's genres, also when the other user opens it.
    $this->actingAs($other)->get($this->user->listenLaterList->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page->where('albums.data.0.genres', ['my own genre']));
    $this->actingAs($this->user)->get($other->listenLaterList->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page->where('albums.data.0.genres', ['pop']));
});

test('an empty array shows the automatic genres again and leaves other users alone', function () {
    $other = User::factory()->create();

    foreach ([[$this->user, 'emo'], [$other, 'jazz']] as [$user, $genre]) {
        AlbumGenreOverride::factory()->create(['user_id' => $user->id, 'album_id' => $this->album->id, 'genres' => [$genre]]);
    }

    AlbumList::factory()->create(['user_id' => $this->user->id])
        ->albums()->attach($this->album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, ['spotify_id' => 'album1', 'genres' => []])
        ->assertOk()
        ->assertSee('pop');

    $album = $this->album->fresh();
    expect($album->genresFor($this->user->id))->toBe(['pop']);
    expect($album->genresFor($other->id))->toBe(['jazz']);
});

test('it cannot change an album that is only in another user\'s list', function () {
    AlbumList::factory()->create(['user_id' => User::factory()->create()->id])
        ->albums()->attach($this->album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(SetAlbumGenres::class, ['spotify_id' => 'album1', 'genres' => ['emo']])
        ->assertHasErrors(['Album not found in any of your lists.']);

    expect($this->album->fresh()->genresFor($this->user->id))->toBe(['pop']);
});
