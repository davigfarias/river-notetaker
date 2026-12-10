<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NoteType;
use App\Support\MindMap;
use App\Support\MindTree;
use App\Support\ReviewSchedule;
use App\ValueObjects\Date;
use Carbon\CarbonImmutable;
use Database\Factories\DisciplineFactory;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Laravel\Scout\Searchable;

/**
 * @property-read int $id
 * @property string $title
 * @property int $discipline_id
 * @property int|null $access_token_id
 * @property array<int, string>|null $tags
 * @property string|null $impressions
 * @property string|null $life_experiences
 * @property string|null $summary
 * @property string|null $ai_summary
 * @property NoteType $type
 * @property Date|null $updated_at
 * @property array{nodes: list<array{key: string, label: string, x: float, y: float}>, edges: list<array{from: string, to: string, bend: float}>}|null $mind_map
 * @property int $review_stage
 * @property CarbonImmutable|null $next_review_at
 * @property CarbonImmutable|null $consolidated_at
 */
#[UseFactory(NoteFactory::class)]
#[Fillable([
    'title',
    'tags',
    'discipline_id',
    'access_token_id',
    'impressions',
    'life_experiences',
    'summary',
    'ai_summary',
    'type',
    'mind_map',
    'review_stage',
    'next_review_at',
    'consolidated_at',
    'updated_at',
])]
#[Table(name: 'notes')]
class Notes extends Model
{
    /** @use HasFactory<DisciplineFactory> */
    use HasFactory, Searchable;

    /**
     * @var array<string, string>
     */
    protected $attributes = ['type' => 'text'];

    public function casts(): array
    {
        return [
            'tags' => 'array',
            'summary' => 'string',
            'ai_summary' => 'string',
            'type' => NoteType::class,
            'mind_map' => 'json:unicode',
            'review_stage' => 'integer',
            'next_review_at' => 'immutable_date',
            'consolidated_at' => 'immutable_datetime',
            'updated_at' => Date::class,
        ];
    }

    /**
     * @return BelongsTo<Disciplines, $this>
     */
    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Disciplines::class);
    }

    /**
     * @return BelongsTo<AccessToken, $this>
     */
    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(AccessToken::class);
    }

    /**
     * Locução do resumo de IA, gerada sob demanda e guardada.
     *
     * @return HasOne<NoteAudio, $this>
     */
    public function audio(): HasOne
    {
        return $this->hasOne(NoteAudio::class, 'note_id');
    }

    /**
     * @return HasMany<Concepts, $this>
     */
    public function concepts(): HasMany
    {
        return $this->hasMany(Concepts::class, 'note_id');
    }

    /**
     * @return HasMany<PastoralAdvices, $this>
     */
    public function pastoral_advice(): HasMany
    {
        return $this->hasMany(PastoralAdvices::class, 'note_id');
    }

    /**
     * @return HasMany<PrincipleNoteLink, $this>
     */
    public function principleLinks(): HasMany
    {
        return $this->hasMany(PrincipleNoteLink::class, 'note_id');
    }

    /**
     * Mind map of the web (one row per topic). The old canvas map stays in `mind_map`.
     *
     * @return HasMany<NoteMindNode, $this>
     */
    public function mindNodes(): HasMany
    {
        return $this->hasMany(NoteMindNode::class, 'note_id');
    }

    /**
     * Topics of the mind map, one per line: the web tree when it has topics, otherwise the old canvas map.
     */
    public function mindMapText(): string
    {
        $tree = MindTree::text($this->mindNodes()->get());

        return $tree !== '' ? $tree : MindMap::text($this->mind_map);
    }

    /**
     * @return HasMany<NoteComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(NoteComment::class, 'note_id');
    }

    /**
     * @return BelongsToMany<ReferenceMaterial, $this>
     */
    public function referenceMaterials(): BelongsToMany
    {
        return $this->belongsToMany(
            ReferenceMaterial::class,
            'note_reference_material',
            'note_id',
            'reference_material_id',
        );
    }

    /**
     * @return MorphMany<ReviewLog, $this>
     */
    public function reviewLogs(): MorphMany
    {
        return $this->morphMany(ReviewLog::class, 'reviewable');
    }

    /**
     * Notas que já têm o resumo escrito à mão. São as únicas que a revisão
     * espaçada cobra: sem resumo não há o que apagar em lacunas.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function summarized(Builder $query): void
    {
        $query->whereNotNull('summary')->where('summary', '!=', '');
    }

    /**
     * O avesso de summarized(): as notas que ainda devem resumo e por isso
     * ficam fora da fila.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function awaitingSummary(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->whereNull('summary')->orWhere('summary', '');
        });
    }

    public function hasSummary(): bool
    {
        return filled($this->summary);
    }

    /**
     * A nota está cobrando revisão na data informada.
     */
    public function isDueForReview(CarbonImmutable $on): bool
    {
        return ! $this->isConsolidated()
            && $this->next_review_at instanceof CarbonImmutable
            && $this->next_review_at->lessThanOrEqualTo($on->startOfDay());
    }

    public function isConsolidated(): bool
    {
        return $this->consolidated_at instanceof CarbonImmutable
            || ReviewSchedule::isConsolidated($this->review_stage ?? 0);
    }

    /**
     * @return array{
     *     title: string,
     *     tags: array<int, string>|null,
     *     discipline_id: int,
     *     impressions: string|null,
     *     life_experiences: string|null,
     *     summary: string|null,
     *     mind_map: string
     * }
     */
    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'tags' => $this->tags,
            'discipline_id' => $this->discipline_id,
            'impressions' => $this->impressions,
            'life_experiences' => $this->life_experiences,
            'summary' => $this->summary,
            'mind_map' => $this->mindMapText(),
        ];
    }
}
