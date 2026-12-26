<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class SpotifyAuthController extends Controller
{
    /**
     * Redirect the user to Spotify's authorization page.
     */
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('spotify')
            ->scopes(['user-read-email', 'playlist-modify-private'])
            ->redirect();
    }

    /**
     * Reconnect the user's Spotify account to request updated scopes.
     */
    public function reconnect(): SymfonyRedirectResponse
    {
        return Socialite::driver('spotify')
            ->scopes(['user-read-email', 'playlist-modify-private'])
            ->with(['show_dialog' => 'true'])
            ->redirect();
    }

    /**
     * Handle the callback from Spotify after authorization.
     *
     * Production takes no new users while the allowlist is empty, so a missing
     * setting cannot open signups to everyone. Existing users can still log in.
     */
    public function callback(): RedirectResponse
    {
        $spotifyUser = Socialite::driver('spotify')->user();

        $user = User::query()->firstOrNew(['spotify_id' => $spotifyUser->getId()]);

        $signupsAreClosed = empty(config('app.signup_allowlist')) && app()->isProduction();

        if (! $user->isAllowlisted() || (! $user->exists && $signupsAreClosed)) {
            return redirect()->route('login')->with(
                'error',
                sprintf('Your Spotify account isn\'t authorized to use %s.', config('app.name')),
            );
        }

        $user->fill([
            'name' => $this->displayName($spotifyUser->getName(), $spotifyUser->getId(), $user->name),
            'email' => $spotifyUser->getEmail(),
            'avatar' => $spotifyUser->getAvatar(),
            'spotify_token' => $spotifyUser->token,
            'spotify_refresh_token' => $spotifyUser->refreshToken,
            'spotify_token_expires_at' => now()->addSeconds($spotifyUser->expiresIn),
        ])->save();

        $user->ensureSystemLists();

        Auth::login($user, remember: true);

        return redirect()->route('home');
    }

    /**
     * Pick the name to store, ignoring Spotify's fallback of the bare user ID
     * when a real name is already known.
     */
    private function displayName(?string $spotifyName, string $spotifyId, ?string $currentName): string
    {
        if (filled($spotifyName) && $spotifyName !== $spotifyId) {
            return $spotifyName;
        }

        return $currentName ?? $spotifyId;
    }

    /**
     * Log the user out.
     */
    public function logout(): RedirectResponse
    {
        Auth::logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    }
}
