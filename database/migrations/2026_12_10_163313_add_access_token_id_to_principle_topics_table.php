<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: principle topics gain an owner (data space), ADR 0011. Principles and categories follow their topic.
 * Existing rows stay null until filled in by hand (dev and production: the topics go to Dave's data space at cutover).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('principle_topics', 'access_token_id')) {
            return;
        }

        Schema::table('principle_topics', function (Blueprint $table): void {
            $table->foreignId('access_token_id')->nullable()->after('id')->constrained('access_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Never drop in production: no down.
    }
};
