<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mind map of a note (web), one row per topic. The old notes.mind_map column stays as it is.
     */
    public function up(): void
    {
        if (! Schema::hasTable('note_mind_nodes')) {
            Schema::create('note_mind_nodes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('note_id')->constrained('notes', indexName: 'nmind_note_foreign')->cascadeOnDelete();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('client_key', 40);
                $table->string('text', 255);
                $table->unsignedInteger('position')->default(0);
                $table->boolean('collapsed')->default(false);
                $table->timestamps();

                $table->unique(['note_id', 'client_key'], 'nmind_note_key_unique');
                $table->index(['note_id', 'parent_id', 'position'], 'nmind_note_parent_index');
            });
        }
    }

    /**
     * Additive only: nothing is dropped.
     */
    public function down(): void {}
};
