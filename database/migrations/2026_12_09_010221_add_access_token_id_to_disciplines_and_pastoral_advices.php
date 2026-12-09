<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: disciplines and pastoral advices gain an owner (data space).
 * Existing rows stay with access_token_id null until the owner is filled in by hand
 * (dev: tinker; production: step of the cutover checklist, with the real token id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disciplines', function (Blueprint $table): void {
            $table->foreignId('access_token_id')->nullable()->after('id')->constrained('access_tokens')->nullOnDelete();
        });

        Schema::table('pastoral_advices', function (Blueprint $table): void {
            $table->foreignId('access_token_id')->nullable()->after('id')->constrained('access_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pastoral_advices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('access_token_id');
        });

        Schema::table('disciplines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('access_token_id');
        });
    }
};
