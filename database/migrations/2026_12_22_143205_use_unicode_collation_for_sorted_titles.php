<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Postgres may sort by byte value, which puts "abba" and "Émilie" after
     * "Zebra". A Unicode collation sorts titles the way people read them.
     */
    public function up(): void
    {
        $this->setCollation('und-x-icu');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->setCollation('default');
    }

    private function setCollation(string $collation): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        Schema::table('albums', function (Blueprint $table) use ($collation) {
            $table->string('title')->collation($collation)->change();
            $table->string('artists')->collation($collation)->change();
        });

        Schema::table('album_lists', function (Blueprint $table) use ($collation) {
            $table->string('title')->collation($collation)->change();
        });
    }
};
