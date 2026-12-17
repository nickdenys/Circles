<?php

use App\Mcp\Servers\AlbumListServer;
use App\Mcp\Tools\GetListAlbums;
use App\Models\Album;
use App\Models\AlbumList;
use App\Models\AlbumReview;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('it returns albums by list id', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Rock Classics',
    ]);

    $album = Album::factory()->create(['title' => 'Abbey Road']);
    $list->albums()->attach($album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => (string) $list->id])
        ->assertOk()
        ->assertSee('Abbey Road');
});

test('it returns albums by list name', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Jazz Collection',
    ]);

    $album = Album::factory()->create(['title' => 'Kind of Blue']);
    $list->albums()->attach($album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Jazz Collection'])
        ->assertOk()
        ->assertSee('Kind of Blue');
});

test('it returns error when list not found', function () {
    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Nonexistent List'])
        ->assertHasErrors(['List not found.']);
});

test('it includes the note from the pivot', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Noted List',
    ]);

    $album = Album::factory()->create(['title' => 'Noted Album']);
    $list->albums()->attach($album->id, [
        'position' => 1,
        'note' => 'Essential listening for Sundays.',
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Noted List'])
        ->assertOk()
        ->assertSee('Essential listening for Sundays.');
});

test('it includes the user\'s rating for a rated album', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Rated List',
    ]);

    $album = Album::factory()->create(['title' => 'Rated Album']);
    $list->albums()->attach($album->id, ['position' => 1]);

    AlbumReview::factory()->create([
        'user_id' => $this->user->id,
        'album_id' => $album->id,
        'rating' => 4.5,
        'review' => 'Gorgeous production.',
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Rated List'])
        ->assertOk()
        ->assertSee('"rating":4.5,"review":"Gorgeous production."');
});

test('it returns a null rating for an unrated album', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Unrated List',
    ]);

    $album = Album::factory()->create(['title' => 'Unrated Album']);
    $list->albums()->attach($album->id, ['position' => 1]);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Unrated List'])
        ->assertOk()
        ->assertSee('"rating":null,"review":null');
});

test('it does not return another user\'s rating', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Shared Taste',
    ]);

    $rated = Album::factory()->create(['title' => 'Both Rated']);
    $unrated = Album::factory()->create(['title' => 'Only Other Rated']);
    $list->albums()->attach($rated->id, ['position' => 1, 'note' => 'first']);
    $list->albums()->attach($unrated->id, ['position' => 2, 'note' => 'second']);

    $otherUser = User::factory()->create();

    AlbumReview::factory()->create(['user_id' => $this->user->id, 'album_id' => $rated->id, 'rating' => 3.5, 'review' => 'Mine.']);
    AlbumReview::factory()->create(['user_id' => $otherUser->id, 'album_id' => $rated->id, 'rating' => 1.5, 'review' => 'Theirs on rated.']);
    AlbumReview::factory()->create(['user_id' => $otherUser->id, 'album_id' => $unrated->id, 'rating' => 2.5, 'review' => 'Theirs on unrated.']);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Shared Taste'])
        ->assertOk()
        ->assertSee('"note":"first","rating":3.5,"review":"Mine."')
        ->assertSee('"note":"second","rating":null,"review":null')
        ->assertDontSee(['"rating":1.5', '"rating":2.5', 'Theirs on rated.', 'Theirs on unrated.']);
});

test('it includes the runtime and when the album was added to the list', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Timed List',
    ]);

    $album = Album::factory()->create(['title' => 'Timed Album', 'runtime_ms' => 2538000]);

    $this->travelTo('2026-03-14 09:30:00');
    $list->albums()->attach($album->id, ['position' => 1]);
    $this->travelBack();

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Timed List'])
        ->assertOk()
        ->assertSee('"runtime_ms":2538000')
        ->assertSee('"added_at":"2026-03-14T09:30:00+00:00"');
});

test('it handles empty lists gracefully', function () {
    $list = AlbumList::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Empty List',
    ]);

    AlbumListServer::actingAs($this->user)
        ->tool(GetListAlbums::class, ['list' => 'Empty List'])
        ->assertOk();
});
