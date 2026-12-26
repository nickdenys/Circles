<?php

use App\Models\Album;
use App\Models\AlbumList;
use App\Models\AlbumReview;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('sharing a list mints a hash and switches sharing on', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->post(route('lists.share.store', $list->id))
        ->assertRedirect();

    $list->refresh();

    expect($list->share_hash)->not->toBeNull()
        ->and($list->isShared())->toBeTrue();
});

test('sharing an already shared list keeps the same hash', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->post(route('lists.share.store', $list->id));
    $hash = $list->refresh()->share_hash;

    $this->actingAs($user)->post(route('lists.share.store', $list->id));

    expect($list->refresh()->share_hash)->toBe($hash);
});

test('unsharing keeps the hash so the same link comes back on a re-share', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->post(route('lists.share.store', $list->id));
    $hash = $list->refresh()->share_hash;

    $this->actingAs($user)
        ->delete(route('lists.share.destroy', $list->id))
        ->assertRedirect();

    expect($list->refresh()->isShared())->toBeFalse()
        ->and($list->share_hash)->toBe($hash);

    $this->actingAs($user)->post(route('lists.share.store', $list->id));

    expect($list->refresh()->isShared())->toBeTrue()
        ->and($list->share_hash)->toBe($hash);
});

test('replacing the share link gives a new one and ends the old one', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);
    $list->share();
    $oldUrl = $list->shareUrl();

    $this->actingAs($user)
        ->put(route('lists.share.update', $list->id))
        ->assertRedirect();

    $this->get($oldUrl)->assertNotFound();
    $this->get($list->refresh()->shareUrl())->assertSuccessful();

    $list->unshare();
    $list->share();
    $this->get($oldUrl)->assertNotFound();
});

test('replacing the link of a list that is not shared does not share it', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->put(route('lists.share.update', $list->id))->assertRedirect();

    $this->get($list->refresh()->shareUrl())->assertNotFound();
});

test('a user cannot replace the share link of someone else\'s list', function () {
    $list = AlbumList::factory()->create();
    $list->share();

    $this->actingAs(User::factory()->create())
        ->put(route('lists.share.update', $list->id))
        ->assertForbidden();

    $this->get($list->shareUrl())->assertSuccessful();
});

test('a user cannot share someone else\'s list', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($other)
        ->post(route('lists.share.store', $list->id))
        ->assertForbidden();

    expect($list->refresh()->isShared())->toBeFalse();
});

test('a guest can open a shared list without an account', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id, 'title' => 'Sunday Spins']);
    $list->share();

    $this->get($list->shareUrl())
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Lists/Shared')
            ->where('list.title', 'Sunday Spins')
        );
});

test('a shared list carries its albums', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id, 'sort' => 'title', 'direction' => 'asc']);

    foreach (['Zebra', 'Apple'] as $position => $title) {
        $album = Album::factory()->create(['title' => $title, 'spotify_id' => "id{$title}", 'genres' => ['emo']]);
        $list->albums()->attach($album->id, ['position' => $position + 1]);
    }

    $list->share();

    $this->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('albums.data.0.title', 'Apple')
            ->where('albums.data.0.genres', ['emo'])
            ->where('albums.data.0.spotifyUrl', 'https://open.spotify.com/album/idApple')
            ->where('albums.data.1.title', 'Zebra')
            ->where('list.albumsCount', 2)
        );
});

test('a shared Reviewed list shows the owner scores and reviews', function () {
    $user = User::factory()->create();
    $list = $user->reviewedList;
    $album = Album::factory()->create();
    $list->albums()->attach($album->id, ['position' => 1]);
    AlbumReview::factory()->create([
        'user_id' => $user->id,
        'album_id' => $album->id,
        'rating' => 4.5,
        'review' => 'Timeless',
    ]);

    $list->share();

    $this->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('albums.data.0.rating', 4.5)
            ->where('albums.data.0.review', 'Timeless')
        );
});

test('a shared custom list shows the owner scores only when it shows scores, and never the reviews', function (bool $showScores, ?float $expectedRating) {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id, 'show_scores' => $showScores]);
    $album = Album::factory()->create();
    $list->albums()->attach($album->id, ['position' => 1]);
    AlbumReview::factory()->create([
        'user_id' => $user->id,
        'album_id' => $album->id,
        'rating' => 3.5,
        'review' => 'Timeless',
    ]);

    $list->share();

    $this->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('list.showScores', $showScores)
            ->where('albums.data.0.rating', $expectedRating)
            ->where('albums.data.0.review', null)
        );
})->with([
    'scores on' => [true, 3.5],
    'scores off' => [false, null],
]);

test('an unshared list is a 404 on its share url', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);
    $list->share();
    $url = $list->shareUrl();

    $list->unshare();

    $this->get($url)->assertNotFound();
});

test('an unknown hash is a 404', function () {
    $this->get(route('lists.shared', ['shareHash' => 'nosuchhashatall']))->assertNotFound();
});

test('the shared page never carries the sidebar lists of the owner', function () {
    $user = User::factory()->create();
    AlbumList::factory()->create(['user_id' => $user->id, 'title' => 'Private Stash']);
    $list = AlbumList::factory()->create(['user_id' => $user->id]);
    $list->share();

    $this->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sidebarLists', []))
        ->assertDontSee('Private Stash');
});

test('a guest reaching a shared list still cannot open the owner list pages', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);
    $list->share();

    $this->get($list->shareUrl())->assertSuccessful();

    $this->get(route('lists.show', ['listSlug' => $list->slug]))->assertRedirect(route('login'));
    $this->get(route('lists.index'))->assertRedirect(route('login'));
});

test('the list detail page passes the sharing state to the owner', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('list.isShared', false)
            ->where('list.shareUrl', null)
        );

    $list->share();

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('list.isShared', true)
            ->where('list.shareUrl', $list->shareUrl())
        );
});

test('the shared page renders outside the authenticated shell', function () {
    $component = file_get_contents(resource_path('js/Pages/Lists/Shared.tsx'));

    expect($component)
        ->toContain('Shared.layout')
        ->toContain('PublicLayout');
});

test('the share button and dialog are wired into the list detail page', function () {
    $component = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($component)
        ->toContain('id="share-list-button"')
        ->toContain('ShareListDialog');
});

test('a shared list opens with the default view its owner chose', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id, 'updated_at' => now()->subWeek()]);
    $list->share();
    $updatedAt = $list->refresh()->updated_at;

    $this->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page->where('list.viewMode', null));

    $this->travel(1)->hours();
    $this->actingAs($user)
        ->patchJson(route('lists.view.update', $list->id), ['view_mode' => 'grid'])
        ->assertNoContent();

    expect($list->refresh()->updated_at->equalTo($updatedAt))->toBeTrue();

    $this->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page->where('list.viewMode', 'grid'));
    $this->get(route('lists.show', $list))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('list.viewMode', 'grid'));
});

test('only the owner can set the view, and only to one that exists', function () {
    $list = AlbumList::factory()->create(['view_mode' => 'list']);

    $this->actingAs(User::factory()->create())
        ->patchJson(route('lists.view.update', $list->id), ['view_mode' => 'grid'])
        ->assertForbidden();

    $this->actingAs($list->user)
        ->patchJson(route('lists.view.update', $list->id), ['view_mode' => 'carousel'])
        ->assertJsonValidationErrors('view_mode');

    expect($list->refresh()->view_mode->value)->toBe('list');
});

test('a shared list names its owner without exposing the rest of their account', function () {
    $owner = User::factory()->create(['name' => 'Nick', 'avatar' => 'https://i.scdn.co/image/nick']);
    $list = AlbumList::factory()->create(['user_id' => $owner->id]);
    $list->share();

    $this->actingAs(User::factory()->create(['name' => 'Visitor']))
        ->get($list->shareUrl())
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('list.owner', ['name' => 'Nick', 'avatar' => 'https://i.scdn.co/image/nick'])
        );
});

test('a visitor taken off the allowlist sees a shared list as a guest', function () {
    $list = AlbumList::factory()->create();
    $list->share();
    $visitor = User::factory()->create();

    config(['app.signup_allowlist' => ['someone_else']]);

    $this->actingAs($visitor)
        ->get($list->shareUrl())
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth', null)
            ->where('sidebarLists', [])
        );
});

test('the share dialog sets the default view, apart from the view the owner browses in', function () {
    expect(file_get_contents(resource_path('js/Pages/Lists/ShareListDialog.tsx')))
        ->toContain('.patch(`/lists/${listId}/view`, { view_mode: mode }')
        ->toContain('onChange={changeDefaultView}')
        ->toContain('idPrefix="share-"');

    expect(file_get_contents(resource_path('js/Pages/Lists/Show.tsx')))
        ->toContain("defaultView={list.viewMode ?? 'table'}")
        ->toContain('window.localStorage.setItem(`list-${list.id}-view`, mode)')
        ->not->toContain('/view`');
});
