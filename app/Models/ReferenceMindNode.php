<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * One topic of a work's mind map (web). The tree comes from parent_id + position.
 *
 * @property int $id
 * @property int $reference_material_id
 * @property int|null $parent_id
 * @property string $client_key
 * @property string $text
 * @property int $position
 * @property bool $collapsed
 */
#[Fillable(['reference_material_id', 'parent_id', 'client_key', 'text', 'position', 'collapsed'])]
#[Table(name: 'reference_mind_nodes')]
class ReferenceMindNode extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['collapsed' => 'boolean', 'position' => 'integer', 'parent_id' => 'integer'];
    }
}
