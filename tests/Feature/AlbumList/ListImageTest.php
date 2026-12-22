<?php

use App\Models\Album;
use App\Models\AlbumList;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(AlbumList::IMAGE_DISK);
});

test('a list without an uploaded image exposes no image url', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn ($page) => $page->where('list.imageUrl', null));
});

test('the owner can upload an image and it replaces the previous one', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->post(route('lists.image.store', $list->id), ['image' => UploadedFile::fake()->image('first.jpg')])
        ->assertRedirect();

    $first = $list->refresh()->image_path;
    Storage::disk(AlbumList::IMAGE_DISK)->assertExists($first);

    $this->actingAs($user)
        ->post(route('lists.image.store', $list->id), ['image' => UploadedFile::fake()->image('second.png')])
        ->assertRedirect();

    $second = $list->refresh()->image_path;
    expect($second)->not->toBe($first);
    Storage::disk(AlbumList::IMAGE_DISK)->assertMissing($first);
    Storage::disk(AlbumList::IMAGE_DISK)->assertExists($second);

    $this->actingAs($user)
        ->get(route('lists.show', $list))
        ->assertInertia(fn ($page) => $page->where('list.imageUrl', Storage::disk(AlbumList::IMAGE_DISK)->url($second)));
});

test('system lists can get an image too', function () {
    $user = User::factory()->create();
    $list = $user->albumLists()->where('type', 'system')->firstOrFail();

    $this->actingAs($user)
        ->post(route('lists.image.store', $list->id), ['image' => UploadedFile::fake()->image('cover.jpg')])
        ->assertRedirect();

    expect($list->refresh()->image_path)->not->toBeNull();
});

test('removing the image falls back to the album covers and deletes the file', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();
    $list->replaceImage(UploadedFile::fake()->image('cover.jpg'));
    $path = $list->image_path;

    $this->actingAs($user)
        ->delete(route('lists.image.destroy', $list->id))
        ->assertRedirect();

    expect($list->refresh()->image_path)->toBeNull();
    Storage::disk(AlbumList::IMAGE_DISK)->assertMissing($path);
});

test('deleting a list deletes its image', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();
    $list->replaceImage(UploadedFile::fake()->image('cover.jpg'));
    $path = $list->image_path;

    $this->actingAs($user)->delete(route('lists.destroy', $list->id));

    Storage::disk(AlbumList::IMAGE_DISK)->assertMissing($path);
});

test('non-image uploads are rejected, even when named like an image', function (UploadedFile $file) {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->post(route('lists.image.store', $list->id), ['image' => $file])
        ->assertSessionHasErrors('image');

    expect($list->refresh()->image_path)->toBeNull();
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
    'php source named .jpg' => fn () => realUpload('<?php echo 1;', 'cover.jpg', 'image/jpeg'),
    'svg named .png' => fn () => realUpload('<svg xmlns="http://www.w3.org/2000/svg"/>', 'cover.png', 'image/png'),
]);

test('uploads that are not square or too large are rejected and keep the current image', function (UploadedFile $file, string $message) {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();
    $list->replaceImage(UploadedFile::fake()->image('current.jpg'));
    $current = $list->image_path;

    $this->actingAs($user)
        ->post(route('lists.image.store', $list->id), ['image' => $file])
        ->assertSessionHasErrors(['image' => $message]);

    expect($list->refresh()->image_path)->toBe($current);
    Storage::disk(AlbumList::IMAGE_DISK)->assertExists($current);
})->with([
    'wide banner' => [fn () => UploadedFile::fake()->image('banner.jpg', 1600, 400), 'The list image must be square.'],
    'just over 2 MB' => [fn () => UploadedFile::fake()->image('huge.jpg', 500, 500)->size(2049), 'The list image can be at most 2 MB.'],
]);

test('a square image of exactly 2 MB is accepted', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();

    $this->actingAs($user)
        ->post(route('lists.image.store', $list->id), ['image' => UploadedFile::fake()->image('cover.jpg', 800, 800)->size(2048)])
        ->assertSessionHasNoErrors();

    expect($list->refresh()->image_path)->not->toBeNull();
});

test('a user cannot change the image of someone else\'s list', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $list = AlbumList::factory()->for($owner)->create();
    $list->replaceImage(UploadedFile::fake()->image('cover.jpg'));

    $this->actingAs($other)
        ->post(route('lists.image.store', $list->id), ['image' => UploadedFile::fake()->image('mine.jpg')])
        ->assertForbidden();

    $this->actingAs($other)
        ->delete(route('lists.image.destroy', $list->id))
        ->assertForbidden();

    expect($list->refresh()->image_path)->not->toBeNull();
});

test('the overview, home and shared page carry the uploaded image', function () {
    $user = User::factory()->create();
    $list = AlbumList::factory()->for($user)->create();
    $list->albums()->attach(Album::factory()->create(['cover_url' => 'https://i.scdn.co/image/newest']), ['position' => 1]);
    $list->replaceImage(UploadedFile::fake()->image('cover.jpg', 900, 900));
    $list->share();
    $url = $list->imageUrl();

    $this->actingAs($user)
        ->get(route('lists.index'))
        ->assertInertia(fn ($page) => $page->where('lists.data.2.imageUrl', $url));

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('lists.2.imageUrl', $url));

    $this->get(route('lists.shared', ['shareHash' => $list->share_hash]))
        ->assertInertia(fn ($page) => $page->where('list.imageUrl', $url))
        ->assertSee('<meta property="og:image" content="'.url($url).'"', false)
        ->assertSee('<meta property="og:image:width" content="900"', false)
        ->assertSee('<meta property="og:image:height" content="900"', false);
});

test('the shared page still loads when the uploaded image is missing or damaged', function (?string $contents) {
    $list = AlbumList::factory()->create();
    $list->replaceImage(UploadedFile::fake()->image('cover.jpg'));
    $list->share();

    $disk = Storage::disk(AlbumList::IMAGE_DISK);
    $contents === null ? $disk->delete($list->image_path) : $disk->put($list->image_path, $contents);

    $this->get($list->shareUrl())->assertSuccessful();
})->with([
    'missing' => [null],
    'cut off' => ["\x89PNG"],
]);

/**
 * An upload backed by a real file, so its type is sniffed from the content
 * instead of trusted from the name the way UploadedFile::fake() does.
 */
function realUpload(string $contents, string $name, string $mimeType): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, $mimeType, null, true);
}
