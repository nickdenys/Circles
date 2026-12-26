<?php

namespace App\Mcp\Tools;

use App\Models\Album;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Replace the genres of an album that is in one of the user\'s lists. The change shows in all of the user\'s lists that contain the album, including shared ones, and never in the lists of other users. Pass an empty array to remove the user\'s own genres and show the automatic ones again.')]
class SetAlbumGenres extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'spotify_id' => ['required', 'string'],
            'genres' => ['present', 'array', 'max:20'],
            'genres.*' => ['required', 'string', 'max:50'],
        ]);

        $album = Album::query()
            ->where('spotify_id', $validated['spotify_id'])
            ->whereHas('albumLists', fn ($query) => $query->where('user_id', $request->user()->id))
            ->first();

        if (! $album) {
            return Response::error('Album not found in any of your lists.');
        }

        $genres = collect($validated['genres'])
            ->map(fn (string $genre) => Str::lower(Str::squish($genre)))
            ->unique()
            ->values()
            ->all();

        if ($genres === []) {
            $album->genreOverrides()->where('user_id', $request->user()->id)->delete();
        } else {
            $album->genreOverrides()->updateOrCreate(['user_id' => $request->user()->id], ['genres' => $genres]);
        }

        return Response::json([
            'message' => $genres === []
                ? "Removed your own genres of \"{$album->title}\". It shows the automatic ones again."
                : "Set the genres of \"{$album->title}\" to ".implode(', ', $genres).'.',
            'album' => [
                'spotify_id' => $album->spotify_id,
                'title' => $album->title,
                'artists' => $album->artists,
                'genres' => $album->genresFor($request->user()->id),
            ],
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'spotify_id' => $schema->string()
                ->description('Spotify album ID')
                ->required(),
            'genres' => $schema->array()
                ->items($schema->string())
                ->description('The full list of genres, most important first (e.g. ["indie rock", "emo"]). Replaces the current genres and is saved in lowercase.')
                ->required(),
        ];
    }
}
