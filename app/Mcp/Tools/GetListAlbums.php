<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesAlbumList;
use App\Models\AlbumReview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get all albums in a specific list, including the user\'s score (rating from 0.5 to 5, or null if unrated) and written review for each album, when it was added to the list, and its runtime in milliseconds.')]
#[IsReadOnly]
class GetListAlbums extends Tool
{
    use ResolvesAlbumList;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'list' => ['required', 'string'],
        ]);

        $user = $request->user();
        $list = $this->resolveList($user, $validated['list']);

        if (! $list) {
            return Response::error('List not found.');
        }

        $list->load(['albums.genreOverrides' => fn ($query) => $query->where('user_id', $user->id)]);

        $reviews = AlbumReview::query()
            ->where('user_id', $user->id)
            ->whereIn('album_id', $list->albums->pluck('id'))
            ->get()
            ->keyBy('album_id');

        $albums = $list->albums->map(fn ($album) => [
            'spotify_id' => $album->spotify_id,
            'title' => $album->title,
            'artists' => $album->artists,
            'cover_url' => $album->cover_url,
            'release_date' => $album->release_date,
            'genres' => $album->genresFor($user->id),
            'album_type' => $album->album_type,
            'total_tracks' => $album->total_tracks,
            'runtime_ms' => $album->runtime_ms,
            'note' => $album->pivot->note,
            'rating' => $reviews->get($album->id)?->rating,
            'review' => $reviews->get($album->id)?->review,
            'added_at' => $album->pivot->created_at?->toIso8601String(),
        ]);

        return Response::json($albums);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()
                ->description('List name or ID')
                ->required(),
        ];
    }
}
