<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mind map of a work (web): one row per topic, a tree by parent_id. Not the old concept map
     * (reference_map_nodes / reference_map_edges), which the Livewire app keeps using.
     */
    public function up(): void
    {
        if (! Schema::hasTable('reference_mind_nodes')) {
            Schema::create('reference_mind_nodes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reference_material_id')->constrained('reference_materials', indexName: 'rmind_material_foreign')->cascadeOnDelete();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('client_key', 40);
                $table->string('text', 255);
                $table->unsignedInteger('position')->default(0);
                $table->boolean('collapsed')->default(false);
                $table->timestamps();

                $table->unique(['reference_material_id', 'client_key'], 'rmind_material_key_unique');
                $table->index(['reference_material_id', 'parent_id', 'position'], 'rmind_material_parent_index');
            });
        }
    }

    /**
     * Sem drop de propósito: esta migration só acrescenta (ver DATABASE_SAFETY.md).
     */
    public function down(): void {}
};
