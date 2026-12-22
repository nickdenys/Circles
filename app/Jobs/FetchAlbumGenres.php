<?php

namespace App\Jobs;

use App\Models\Album;
use App\Services\MusicBrainzService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

class FetchAlbumGenres implements ShouldQueue
{
    use Queueable;

    private const array RETRY_DELAYS = [60, 300, 900, 3600];

    public int $tries = 5;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Album $album,
        public bool $bypassCache = false,
    ) {}

    /**
     * Execute the job.
     *
     * A failed lookup releases the job instead of throwing, so that adding an
     * album still succeeds when the queue runs synchronously.
     */
    public function handle(): void
    {
        if ($this->album->refresh()->has_manual_genres) {
            return;
        }

        $artist = str($this->album->artists)->before(',')->trim()->toString();

        $musicBrainz = new MusicBrainzService;

        if ($this->bypassCache) {
            $musicBrainz->bypassCache();
        }

        try {
            $genres = $musicBrainz->getAlbumGenres($this->album->title, $artist);
        } catch (ConnectionException|RequestException $exception) {
            $delay = self::RETRY_DELAYS[$this->attempts() - 1] ?? null;

            $delay === null ? $this->fail($exception) : $this->release($delay);

            return;
        }

        if ($this->album->refresh()->has_manual_genres) {
            return;
        }

        $this->album->update(['genres' => $genres]);
    }
}
