<?php

use App\Models\AlbumList;
use App\Models\AlbumListSlugHistory;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

beforeEach(function () {
    $this->spotifyUser = (new SocialiteUser)->setRaw([
        'id' => 'spotify_123',
        'display_name' => 'Test User',
        'email' => 'test@example.com',
        'images' => [['url' => 'https://example.com/avatar.jpg']],
    ])->map([
        'id' => 'spotify_123',
        'name' => 'Test User',
        'email' => 'test@example.com',
        'avatar' => 'https://example.com/avatar.jpg',
    ]);

    $this->spotifyUser->token = 'fake-access-token';
    $this->spotifyUser->refreshToken = 'fake-refresh-token';
    $this->spotifyUser->expiresIn = 3600;
});

test('unauthenticated users are redirected to login page', function () {
    $this->get('/')->assertRedirect('/login');
});

test('login page is accessible to guests', function () {
    $this->get('/login')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('Auth/Login'));
});

test('authenticated users are redirected away from login page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/login')
        ->assertRedirect('/');
});

test('spotify redirect sends user to spotify authorization', function () {
    Socialite::fake('spotify');

    $this->get(route('spotify.redirect'))->assertRedirect();
});

test('spotify callback creates a new user on first login', function () {
    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))
        ->assertRedirect(route('home'));

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', [
        'spotify_id' => 'spotify_123',
        'name' => 'Test User',
        'email' => 'test@example.com',
        'avatar' => 'https://example.com/avatar.jpg',
    ]);
});

test('spotify callback updates existing user on subsequent login', function () {
    $existingUser = User::factory()->create([
        'spotify_id' => 'spotify_123',
        'name' => 'Old Name',
    ]);

    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))
        ->assertRedirect(route('home'));

    $this->assertAuthenticated();
    expect($existingUser->fresh())
        ->name->toBe('Test User')
        ->email->toBe('test@example.com');
    expect(User::count())->toBe(1);
});

test('spotify callback keeps the stored name when spotify returns the user id as display name', function (?string $displayName) {
    $existingUser = User::factory()->create([
        'spotify_id' => '116693709',
        'name' => 'Nick Denys',
    ]);

    $spotifyUser = (new SocialiteUser)->map([
        'id' => '116693709',
        'name' => $displayName,
        'avatar' => 'https://example.com/avatar.jpg',
    ]);
    $spotifyUser->token = 'fake-access-token';
    $spotifyUser->refreshToken = 'fake-refresh-token';
    $spotifyUser->expiresIn = 3600;

    Socialite::fake('spotify', $spotifyUser);

    $this->get(route('spotify.callback'))->assertRedirect(route('home'));

    expect($existingUser->fresh())
        ->name->toBe('Nick Denys')
        ->spotify_token->toBe('fake-access-token');
})->with(['id as display name' => '116693709', 'no display name' => null]);

test('allowlisted spotify id is allowed to sign up', function () {
    Config::set('app.signup_allowlist', ['spotify_123']);

    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))
        ->assertRedirect(route('home'));

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', ['spotify_id' => 'spotify_123']);
});

test('non-allowlisted spotify id is rejected with a flash error', function () {
    Config::set('app.signup_allowlist', ['someone_else']);

    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', sprintf(
            'Your Spotify account isn\'t authorized to use %s.',
            config('app.name'),
        ));

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['spotify_id' => 'spotify_123']);
});

test('spotify tokens are stored securely', function () {
    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'));

    $user = User::where('spotify_id', 'spotify_123')->first();

    expect($user->spotify_token)->toBe('fake-access-token');
    expect($user->spotify_refresh_token)->toBe('fake-refresh-token');
    expect($user->spotify_token_expires_at)->toBeInstanceOf(Carbon\Carbon::class);
});

test('user can log out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

/**
 * Log in through Spotify, then drop the session and keep only the remember cookie.
 */
function keepOnlyRememberCookie(TestCase $test): void
{
    Socialite::fake('spotify', $test->spotifyUser);

    $name = Auth::guard('web')->getRecallerName();
    $cookie = $test->get(route('spotify.callback'))->getCookie($name);

    expect($cookie->getExpiresTime())->toBe(now()->addDays(30)->getTimestamp());

    $test->flushSession();
    Auth::forgetGuards();
    $test->withCookie($name, $cookie->getValue());
}

test('user is still logged in after the session ends', function () {
    $this->freezeSecond();
    keepOnlyRememberCookie($this);

    $this->get(route('home'))->assertSuccessful();

    $this->assertAuthenticatedAs(User::where('spotify_id', 'spotify_123')->first());
});

test('a remembered login ends when the user logs out', function () {
    $this->freezeSecond();
    keepOnlyRememberCookie($this);

    $this->post(route('logout'))->assertRedirect(route('login'));
    Auth::forgetGuards();

    $this->get(route('home'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a remembered login ends when the user is taken off the allowlist', function () {
    $this->freezeSecond();
    keepOnlyRememberCookie($this);

    Config::set('app.signup_allowlist', ['someone_else']);
    $this->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    Config::set('app.signup_allowlist', ['spotify_123']);
    Auth::forgetGuards();
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('user model correctly detects expired spotify token', function () {
    $user = User::factory()->create();
    expect($user->isSpotifyTokenExpired())->toBeFalse();

    $expiredUser = User::factory()->withExpiredToken()->create();
    expect($expiredUser->isSpotifyTokenExpired())->toBeTrue();
});

test('a logged in user taken off the allowlist is logged out', function () {
    $user = User::factory()->create();
    $rememberToken = $user->remember_token;

    Config::set('app.signup_allowlist', [$user->spotify_id]);
    $this->actingAs($user)->get(route('home'))->assertSuccessful();

    Config::set('app.signup_allowlist', ['someone_else']);
    $this->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    $this->assertGuest();
    expect($user->fresh()->remember_token)->not->toBe($rememberToken);
});

test('a background request from a user taken off the allowlist is unauthorized', function () {
    Config::set('app.signup_allowlist', ['someone_else']);

    $this->actingAs(User::factory()->create())
        ->getJson(route('lists.index'))
        ->assertUnauthorized();

    $this->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    $this->assertGuest();
});

test('a user taken off the allowlist is logged out before the url is looked up', function (string $method, string $url, array $headers, int $status) {
    $user = User::factory()->create();
    $list = AlbumList::factory()->create(['user_id' => $user->id, 'slug' => 'new-name']);
    AlbumListSlugHistory::query()->create([
        'album_list_id' => $list->id,
        'user_id' => $user->id,
        'slug' => 'old-name',
        'created_at' => now(),
    ]);
    Config::set('app.signup_allowlist', ['someone_else']);

    $this->actingAs($user)
        ->call($method, $url, server: $headers)
        ->assertStatus($status)
        ->assertRedirect(route('login'));

    $this->assertGuest();
})->with([
    'renamed list' => ['GET', '/lists/old-name', [], 302],
    'missing list' => ['GET', '/lists/nope', [], 302],
    'missing list id through Inertia' => ['PUT', '/lists/99999', ['HTTP_X_INERTIA' => 'true'], 303],
]);

test('an existing user taken off the allowlist cannot log in again', function () {
    $user = User::factory()->create(['spotify_id' => 'spotify_123', 'spotify_token' => 'old-token']);
    Config::set('app.signup_allowlist', ['someone_else']);
    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    $this->assertGuest();
    expect($user->fresh()->spotify_token)->toBe('old-token');
});

test('production takes no new users while the allowlist is empty', function () {
    $this->app['env'] = 'production';
    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('existing users can still log in to production while the allowlist is empty', function () {
    User::factory()->create(['spotify_id' => 'spotify_123']);
    $this->app['env'] = 'production';
    Socialite::fake('spotify', $this->spotifyUser);

    $this->get(route('spotify.callback'))->assertRedirect(route('home'));

    $this->assertAuthenticated();
});
