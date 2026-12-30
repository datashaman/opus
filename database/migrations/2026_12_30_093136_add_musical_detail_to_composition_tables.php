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
        Schema::table('projects', function (Blueprint $table) {
            $table->json('properties')->nullable()->after('description');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->json('properties')->nullable()->after('position');
        });

        Schema::table('motifs', function (Blueprint $table) {
            $table->json('content')->nullable()->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('motifs', function (Blueprint $table) {
            $table->dropColumn('content');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropColumn('properties');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('properties');
        });
    }
};
