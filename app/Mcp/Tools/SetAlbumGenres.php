<?php

namespace App\Mcp\Tools;

use App\Models\Album;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Replace the genres of an album that is in one of the user\'s lists. Genres belong to the album itself, so the change shows in every list that contains it. Automatic genre lookups no longer overwrite them. Pass an empty array to clear the genres and let the next list refresh look them up again.')]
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

        $album->update([
            'genres' => $genres,
            'has_manual_genres' => $genres !== [],
        ]);

        return Response::json([
            'message' => $genres === []
                ? "Cleared the genres of \"{$album->title}\"."
                : "Set the genres of \"{$album->title}\" to ".implode(', ', $genres).'.',
            'album' => [
                'spotify_id' => $album->spotify_id,
                'title' => $album->title,
                'artists' => $album->artists,
                'genres' => $genres,
            ],
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\Contracts\JsonSchema\JsonSchema>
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
