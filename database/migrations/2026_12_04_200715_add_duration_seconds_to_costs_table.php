<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A code run is a Cost with no tokens: what is known about it is how long it took.
     */
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table) {
            $table->unsignedInteger('duration_seconds')->nullable()->after('usd');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('costs', function (Blueprint $table) {
            $table->dropColumn('duration_seconds');
        });
    }
};
