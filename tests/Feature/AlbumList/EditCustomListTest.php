<?php

use App\Models\Album;
use App\Models\AlbumList;
use App\Models\AlbumReview;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('edit button is available for custom lists with pre-filled data', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create([
        'title' => 'My Custom List',
        'description' => 'A great description',
    ]);

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn ($page) => $page
            ->where('list.title', 'My Custom List')
            ->where('list.description', 'A great description')
            ->where('list.type', 'custom')
        );

    $component = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));
    expect($component)->toContain('id="edit-list-button"');
});

test('list data includes id for the update route', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn ($page) => $page
            ->has('list.id')
        );
});

test('user can update a custom list title and description', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create([
        'title' => 'Original Title',
        'description' => 'Original Description',
    ]);

    $this->actingAs($user)
        ->put(route('lists.update', $list), [
            'title' => 'Updated Title',
            'description' => 'Updated Description',
        ])
        ->assertRedirect(route('lists.show', $list->refresh()));

    expect($list)
        ->title->toBe('Updated Title')
        ->description->toBe('Updated Description');
});

test('user can switch scores on and off for a custom list', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create(['title' => 'Best of 2026']);

    $this->actingAs($user)
        ->put(route('lists.update', $list), ['title' => 'Best of 2026', 'show_scores' => true]);

    expect($list->fresh()->show_scores)->toBeTrue();

    $this->actingAs($user)
        ->put(route('lists.update', $list), ['title' => 'Best of 2026', 'show_scores' => false]);

    expect($list->fresh()->show_scores)->toBeFalse();
});

test('a custom list with scores on carries the owner ratings and reviews', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create(['show_scores' => true]);
    $rated = Album::factory()->create();
    $unrated = Album::factory()->create();
    $list->albums()->attach($rated->id, ['position' => 1]);
    $list->albums()->attach($unrated->id, ['position' => 2]);
    AlbumReview::factory()->create(['user_id' => $user->id, 'album_id' => $rated->id, 'rating' => 4.5, 'review' => 'Stunning']);
    AlbumReview::factory()->create(['user_id' => $other->id, 'album_id' => $unrated->id, 'rating' => 1.0]);

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('list.showScores', true)
            ->where('albums.data.0.rating', 4.5)
            ->where('albums.data.0.review', 'Stunning')
            ->where('albums.data.1.rating', null)
        );
});

test('a custom list without scores carries no ratings', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();
    $album = Album::factory()->create();
    $list->albums()->attach($album->id, ['position' => 1]);
    AlbumReview::factory()->create(['user_id' => $user->id, 'album_id' => $album->id, 'rating' => 4.5]);

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('list.showScores', false)
            ->missing('albums.data.0.rating')
        );
});

test('user can clear the description when updating', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create([
        'title' => 'Has Description',
        'description' => 'Some description',
    ]);

    $this->actingAs($user)
        ->put(route('lists.update', $list), [
            'title' => 'Has Description',
            'description' => null,
        ])
        ->assertRedirect(route('lists.show', $list->refresh()));

    expect($list->description)->toBeNull();
});

test('validation requires a title when updating', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create([
        'title' => 'Original Title',
    ]);

    $this->actingAs($user)
        ->put(route('lists.update', $list), [
            'title' => '',
        ])
        ->assertSessionHasErrors('title');

    expect($list->refresh()->title)->toBe('Original Title');
});

test('validation rejects a title longer than 255 characters when updating', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->put(route('lists.update', $list), [
            'title' => str_repeat('a', 256),
        ])
        ->assertSessionHasErrors('title');
});

test('validation rejects a description longer than 1000 characters when updating', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->put(route('lists.update', $list), [
            'title' => 'Valid Title',
            'description' => str_repeat('a', 1001),
        ])
        ->assertSessionHasErrors('description');
});

test('system lists cannot be edited', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->system()->for($user)->create([
        'title' => 'Listen Later',
    ]);

    $this->actingAs($user)
        ->put(route('lists.update', $list), [
            'title' => 'Renamed Listen Later',
        ])
        ->assertForbidden();

    expect($list->refresh()->title)->toBe('Listen Later');
});

test('edit button is not shown for system lists', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->system()->for($user)->create();

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn ($page) => $page
            ->where('list.type', 'system')
        );

    $component = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));
    expect($component)->toContain("list.type === 'custom'");
});

test('users cannot edit lists belonging to other users', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $list = AlbumList::factory()->for($owner)->create([
        'title' => 'Owner List',
    ]);

    $this->actingAs($other)
        ->put(route('lists.update', $list), [
            'title' => 'Hijacked',
        ])
        ->assertForbidden();

    expect($list->refresh()->title)->toBe('Owner List');
});

test('unauthenticated users cannot update lists', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create([
        'title' => 'Original',
    ]);

    $this->put(route('lists.update', $list), [
        'title' => 'Updated',
    ])->assertRedirect(route('login'));

    expect($list->refresh()->title)->toBe('Original');
});
