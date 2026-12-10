<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: concepts gain an owner (data space), ADR 0010.
 * Existing rows stay null until filled in by hand (dev: from the note's owner; production: cutover step).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('concepts', 'access_token_id')) {
            return;
        }

        Schema::table('concepts', function (Blueprint $table): void {
            $table->foreignId('access_token_id')->nullable()->after('id')->constrained('access_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Never drop in production: no down.
    }
};
