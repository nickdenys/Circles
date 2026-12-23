<?php

namespace App\Jobs;

use App\Exceptions\SpotifyAuthExpired;
use App\Models\Album;
use App\Models\User;
use App\Services\SpotifyService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;

class RefreshAlbum implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $uniqueFor = 3600;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Album $album,
        public User $user,
    ) {}

    /**
     * An album that is already waiting for a refresh by the same user is not queued again.
     *
     * Other users get their own job, because each job depends on its user's Spotify connection.
     */
    public function uniqueId(): string
    {
        return $this->album->id.':'.$this->user->id;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $freshData = (new SpotifyService($this->user))->bypassCache()->getAlbum($this->album->spotify_id);
        } catch (SpotifyAuthExpired) {
            return;
        }

        if (! $freshData) {
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1]);
            }

            return;
        }

        $this->album->update(Arr::except($freshData, 'genres'));

        FetchAlbumGenres::dispatch($this->album, bypassCache: true);
    }
}
