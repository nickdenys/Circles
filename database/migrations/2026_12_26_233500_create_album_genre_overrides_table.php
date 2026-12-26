<?php

use App\Jobs\FetchAlbumGenres;
use App\Models\Album;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Manual genres used to be saved on the album, which all users share. Who set
     * them was never recorded, so everyone who has the album in a list keeps a
     * copy. The album itself gets its automatic genres back from a new lookup.
     */
    public function up(): void
    {
        Schema::create('album_genre_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->json('genres');
            $table->timestamps();
            $table->unique(['user_id', 'album_id']);
            $table->index('album_id');
        });

        $albums = DB::table('albums')->where('has_manual_genres', true)->get(['id', 'genres']);

        foreach ($albums as $album) {
            $userIds = DB::table('album_album_list')
                ->join('album_lists', 'album_lists.id', '=', 'album_album_list.album_list_id')
                ->where('album_album_list.album_id', $album->id)
                ->distinct()
                ->pluck('album_lists.user_id');

            DB::table('album_genre_overrides')->insert($userIds->map(fn (int $userId) => [
                'user_id' => $userId,
                'album_id' => $album->id,
                'genres' => $album->genres,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        }

        DB::table('albums')->where('has_manual_genres', true)->update(['genres' => '[]']);

        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn('has_manual_genres');
        });

        Album::query()
            ->findMany($albums->pluck('id'))
            ->each(fn (Album $album) => FetchAlbumGenres::dispatch($album)->afterCommit());
    }

    /**
     * Reverse the migrations. An album has room for one set of manual genres, so
     * the most recently changed one wins.
     */
    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->boolean('has_manual_genres')->default(false)->after('genres');
        });

        foreach (DB::table('album_genre_overrides')->orderBy('updated_at')->orderBy('id')->get() as $override) {
            DB::table('albums')->where('id', $override->album_id)->update([
                'genres' => $override->genres,
                'has_manual_genres' => true,
            ]);
        }

        Schema::dropIfExists('album_genre_overrides');
    }
};
