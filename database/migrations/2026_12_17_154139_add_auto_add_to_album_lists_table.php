<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('album_lists', function (Blueprint $table) {
            $table->unsignedSmallInteger('auto_add_release_year')->nullable()->after('show_scores');
        });

        Schema::table('album_album_list', function (Blueprint $table) {
            $table->boolean('auto_added')->default(false)->after('note');
        });

        Schema::create('album_list_auto_add_exclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['album_list_id', 'album_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('album_list_auto_add_exclusions');

        Schema::table('album_album_list', function (Blueprint $table) {
            $table->dropColumn('auto_added');
        });

        Schema::table('album_lists', function (Blueprint $table) {
            $table->dropColumn('auto_add_release_year');
        });
    }
};
