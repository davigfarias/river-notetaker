<?php

namespace App\Livewire;

use App\Actions\AddAdviceToNote;
use App\Actions\AddConceptToNote;
use App\Actions\DeleteNoteComment;
use App\Actions\GetDisciplineNotes as DisciplineNotes;
use App\Actions\GetLinkableDisciplinePrinciples;
use App\Actions\GetNotePrincipleLinks;
use App\Actions\GetPrincipleTopics;
use App\Actions\GetSingleDisciplineData as DisciplineData;
use App\Actions\GetTags;
use App\Actions\LinkPrincipleToNote;
use App\Actions\ObserveTerm;
use App\Actions\SaveNoteComment;
use App\Actions\SubActions\UpdateNote;
use App\Actions\ToggleDisciplineTopic;
use App\Actions\UnlinkPrincipleFromNote;
use App\Actions\UpdateAdvice;
use App\Actions\UpdateConcept;
use App\DTO\DisciplinesDTO;
use App\DTO\NotesDTO;
use App\DTO\SoleAdviceDTO;
use App\DTO\SoleConceptDTO;
use App\Enums\NoteAnnotatableField;
use App\Models\Disciplines;
use App\Support\MapConcepts;
use App\Models\NoteComment;
use Illuminate\Support\Facades\Blade;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

new #[Title('Disciplinas')] class extends Component
{
    protected DisciplineNotes $disciplineNotes;

    protected DisciplineData $disciplineData;

    protected GetTags $getTags;

    public string $disciplineSlug;

    public DisciplinesDTO $disciplineDTO;

    public string $search = '';

    #[Url(as: 'nota')]
    public ?int $selectedNoteId = null;

    public bool $mobileDetail = false;

    public array $draft = [];

    public array $editing = ['title' => false, 'summary' => false, 'impressions' => false, 'life_experiences' => false];

    public SoleConceptDTO $editConceptForm;

    public ?int $editingConceptId = null;

    public SoleAdviceDTO $editAdviceForm;

    public ?int $editingAdviceId = null;

    public SoleConceptDTO $addConceptForm;

    public bool $addingConcept = false;

    public SoleAdviceDTO $addAdviceForm;

    public bool $addingAdvice = false;

    public string $pendingField = '';

    public string $pendingSnippet = '';

    public string $principleSearch = '';

    public ?int $topicToAdd = null;

    public ?int $viewingPrincipleId = null;

    public ?int $editingCommentId = null;

    public string $commentBody = '';

    public function boot(
        DisciplineData $disciplineData,
        DisciplineNotes $disciplineNotes,
        GetTags $getTags): void
    {
        $this->disciplineData = $disciplineData;
        $this->disciplineNotes = $disciplineNotes;
        $this->getTags = $getTags;
    }

    public function mount(string $slug): void
    {
        $this->disciplineSlug = $slug;

        $discipline = $this->disciplineData
            ->handle($slug, (int) session('access_token_id'))
            ->data;

        abort_unless($discipline instanceof DisciplinesDTO, 404);

        $this->disciplineDTO = $discipline;

        if ($this->selectedNoteId === null || ! $this->notes->contains('id', $this->selectedNoteId)) {
            $this->selectedNoteId = $this->notes->first()?->id;
        } else {
            // A URL pediu esta nota: no celular abre nela, não na lista.
            $this->mobileDetail = true;
        }
    }

    /**
     * @return Collection<int, NotesDTO>
     */
    #[Computed]
    public function notes(): Collection
    {
        return collect(
            $this->disciplineNotes->handle($this->disciplineDTO->id, (int) session('access_token_id'))->data ?? []
        );
    }

    #[Computed]
    public function selectedNote(): ?NotesDTO
    {
        return $this->notes->firstWhere('id', $this->selectedNoteId) ?? $this->notes->first();
    }

    public function selectNote(int $id): void
    {
        $this->reset('editing', 'draft', 'editingConceptId', 'editingAdviceId', 'addingConcept', 'addingAdvice');
        $this->resetValidation();

        $this->selectedNoteId = $id;
        $this->mobileDetail = true;
    }

    /**
     * @return Collection<string, Collection<int, \App\Models\PrincipleNoteLink>>
     */
    #[Computed]
    public function notePrincipleLinks(): Collection
    {
        return app(GetNotePrincipleLinks::class)
            ->handle($this->selectedNote->id)
            ->data
            ->groupBy(fn ($link) => $link->field->value);
    }

    /**
     * @return Collection<string, Collection<int, NoteComment>>
     */
    #[Computed]
    public function noteComments(): Collection
    {
        return NoteComment::where('note_id', $this->selectedNote->id)
            ->get()
            ->groupBy(fn ($comment) => $comment->field->value);
    }

    /**
     * @return Collection<int, \App\Models\Principle>
     */
    #[Computed]
    public function linkablePrinciples(): Collection
    {
        return app(GetLinkableDisciplinePrinciples::class)->handle($this->disciplineDTO->id)->data;
    }

    /**
     * @return Collection<int, \App\Models\Principle>
     */
    #[Computed]
    public function filteredLinkablePrinciples(): Collection
    {
        $principles = $this->linkablePrinciples;

        if (blank($this->principleSearch)) {
            return $principles;
        }

        $term = mb_strtolower($this->principleSearch);

        return $principles
            ->filter(fn ($p) => str_contains(mb_strtolower($p->title ?? $p->concept->term), $term))
            ->values();
    }

    /**
     * @return Collection<int, \App\Models\PrincipleTopic>
     */
    #[Computed]
    public function allPrincipleTopics(): Collection
    {
        return app(GetPrincipleTopics::class)->handle()->data;
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function linkedTopicIds(): array
    {
        return Disciplines::query()->where('access_token_id', (int) session('access_token_id'))->findOrFail($this->disciplineDTO->id)->principleTopics->pluck('id')->all();
    }

    public function updatedTopicToAdd(ToggleDisciplineTopic $action): void
    {
        $topicId = $this->topicToAdd;
        $this->topicToAdd = null;

        if ($topicId === null || in_array($topicId, $this->linkedTopicIds, true)) {
            return;
        }

        $this->toggleTopic($topicId, $action);
    }

    public function toggleTopic(int $topicId, ToggleDisciplineTopic $action): void
    {
        $outcome = $action->handle($this->disciplineDTO->id, $topicId, (int) session('access_token_id'));

        if (! $outcome->success) {
            Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger');
        }

        unset($this->linkedTopicIds, $this->linkablePrinciples, $this->filteredLinkablePrinciples);
    }

    /**
     * @param  Collection<int, \App\Models\PrincipleNoteLink>  $links
     * @param  Collection<int, NoteComment>  $comments
     */
    public function renderWithLinks(string $markdown, Collection $links, ?Collection $comments = null, ?string $headingIdPrefix = null): string
    {
        $html = Str::markdownRich($markdown, [], $headingIdPrefix);
        $commentIcon = $comments?->isNotEmpty()
            ? Blade::render('<flux:icon.chat-bubble-left-ellipsis variant="micro" class="ml-0.5 inline size-3.5 align-text-top" />')
            : '';

        // Blocos mermaid ficam de fora: um <mark> dentro do fonte quebraria o diagrama.
        $parts = preg_split('#(<pre><code class="language-mermaid">.*?</code></pre>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                continue;
            }

            $part = MapConcepts::chips($part);

            foreach ($links as $link) {
                $escaped = e($link->snippet);
                $principleLabel = $link->principle->title ?? $link->principle->concept->term;

                $part = str_replace(
                    $escaped,
                    '<mark class="cursor-pointer rounded bg-primary/20 px-0.5" role="button" tabindex="0" aria-label="Ver princípio: '.e($principleLabel).'" wire:click="viewPrinciple('.$link->principle_id.')" data-link-id="'.$link->id.'">'.$escaped.'</mark>',
                    $part
                );
            }

            foreach ($comments ?? [] as $comment) {
                $escaped = e($comment->snippet);

                $part = str_replace(
                    $escaped,
                    '<mark class="cursor-pointer rounded bg-amber-300/40 px-0.5 text-inherit hover:bg-amber-300/60 dark:bg-amber-400/25 dark:hover:bg-amber-400/40" role="button" tabindex="0" aria-label="Ver comentário" wire:click="viewComment('.$comment->id.')" data-comment-id="'.$comment->id.'">'.$escaped.$commentIcon.'</mark>',
                    $part
                );
            }

            $parts[$index] = $part;
        }

        return implode('', $parts);
    }

    #[Computed]
    public function viewingPrinciple(): ?\App\Models\Principle
    {
        return $this->viewingPrincipleId === null
            ? null
            : \App\Models\Principle::with(['principleTopic', 'concept'])->find($this->viewingPrincipleId);
    }

    public function viewPrinciple(int $principleId): void
    {
        $this->viewingPrincipleId = $principleId;
        unset($this->viewingPrinciple);
        $this->modal('view-principle')->show();
    }

    public function startLinkingPrinciple(string $field, string $snippet): void
    {
        if (! NoteAnnotatableField::tryFrom($field)) {
            return;
        }

        $this->pendingField = $field;
        $this->pendingSnippet = $snippet;
        $this->principleSearch = '';
        $this->modal('link-principle')->show();
    }

    public function linkPendingPrinciple(int $principleId, LinkPrincipleToNote $action): void
    {
        $outcome = $action->handle($principleId, $this->selectedNote->id, $this->pendingField, $this->pendingSnippet);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->modal('link-principle')->close();
            $this->reset('pendingField', 'pendingSnippet', 'principleSearch');
            unset($this->notePrincipleLinks);
        }
    }

    public function startCommenting(string $field, string $snippet): void
    {
        if (! NoteAnnotatableField::tryFrom($field)) {
            return;
        }

        $this->pendingField = $field;
        $this->pendingSnippet = $snippet;
        $this->editingCommentId = null;
        $this->commentBody = '';
        $this->resetValidation('commentBody');
        $this->modal('note-comment')->show();
    }

    public function viewComment(int $commentId): void
    {
        $comment = $this->noteComments->flatten()->firstWhere('id', $commentId);

        if ($comment === null) {
            return;
        }

        $this->editingCommentId = $comment->id;
        $this->pendingSnippet = $comment->snippet;
        $this->commentBody = $comment->body;
        $this->resetValidation('commentBody');
        $this->modal('note-comment')->show();
    }

    public function saveComment(SaveNoteComment $action): void
    {
        $this->validate([
            'commentBody' => 'required|string|max:5000',
            'pendingField' => $this->editingCommentId === null ? ['required', Rule::enum(NoteAnnotatableField::class)] : 'nullable',
        ]);

        $outcome = $action->handle($this->editingCommentId, $this->selectedNote->id, $this->pendingField, $this->pendingSnippet, $this->commentBody);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->modal('note-comment')->close();
            $this->reset('pendingField', 'pendingSnippet', 'editingCommentId', 'commentBody');
            unset($this->noteComments);
        }
    }

    public function deleteComment(DeleteNoteComment $action): void
    {
        if ($this->editingCommentId === null) {
            return;
        }

        $outcome = $action->handle($this->editingCommentId, $this->selectedNote->id);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->modal('note-comment')->close();
            $this->reset('pendingField', 'pendingSnippet', 'editingCommentId', 'commentBody');
            unset($this->noteComments);
        }
    }

    public function unlinkPrincipleFromNote(int $linkId, UnlinkPrincipleFromNote $action): void
    {
        $outcome = $action->handle($linkId);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        unset($this->notePrincipleLinks);
    }

    #[Computed]
    public function allTags(): Collection
    {
        return $this->getTags->handle()->data;
    }

    public function edit(string $field): void
    {
        $this->draft[$field] = $this->selectedNote->{$field};
        $this->editing[$field] = true;
    }

    public function cancelEdit(string $field): void
    {
        $this->editing[$field] = false;
        unset($this->draft[$field]);
        $this->resetValidation();
    }

    public function updateNote(UpdateNote $action, string $field): void
    {
        if ($field === 'title') {
            $this->validate(['draft.title' => 'required|string|min:3|max:255']);
        }

        $outcome = $action->handle($this->selectedNote->id, (int) session('access_token_id'), [$field => $this->draft[$field]]);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->editing[$field] = false;
            unset($this->notes, $this->selectedNote);
        }
    }

    public function toggleTag(string $title, UpdateNote $action): void
    {
        $tags = collect($this->selectedNote->tags);

        $this->draft['tags'] = $tags->contains($title)
            ? $tags->reject($title)->values()->all()
            : $tags->push($title)->all();

        $this->updateNote($action, 'tags');
    }

    public function editConcept(int $id): void
    {
        $concept = collect($this->selectedNote->concepts)->firstWhere('id', $id);

        $this->editingConceptId = $id;
        $this->editConceptForm->term = $concept->term;
        $this->editConceptForm->definition = $concept->definition;
    }

    public function updateConcept(UpdateConcept $action): void
    {
        $this->editConceptForm->validate();

        $outcome = $action->handle($this->editingConceptId, $this->editConceptForm);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->editingConceptId = null;
            unset($this->notes, $this->selectedNote);
        }
    }

    public function editAdvice(int $id): void
    {
        $advice = collect($this->selectedNote->pastoral_advice)->firstWhere('id', $id);

        $this->editingAdviceId = $id;
        $this->editAdviceForm->category = $advice->category;
        $this->editAdviceForm->advice = $advice->advice;
    }

    public function updateAdvice(UpdateAdvice $action): void
    {
        $this->editAdviceForm->validate();

        $outcome = $action->handle($this->editingAdviceId, $this->editAdviceForm->category, $this->editAdviceForm->advice, (int) session('access_token_id'));

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->editingAdviceId = null;
            unset($this->notes, $this->selectedNote);
        }
    }

    public function verifyConceptExistence(ObserveTerm $action): void
    {
        $check = $action->handle(trim($this->addConceptForm->term));

        if ($check->data) {
            Flux::toast(duration: 1800, text: 'O conceito já está registrado no sistema!', variant: 'alert');
        }
    }

    public function addConcept(AddConceptToNote $action): void
    {
        $this->addConceptForm->validate();

        $outcome = $action->handle($this->selectedNote->id, $this->addConceptForm);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->addingConcept = false;
            $this->addConceptForm->reset();
            unset($this->notes, $this->selectedNote);
        }
    }

    public function addAdvice(AddAdviceToNote $action): void
    {
        $this->addAdviceForm->validate();

        $outcome = $action->handle($this->selectedNote->id, $this->addAdviceForm);

        match ($outcome->success) {
            true => Flux::toast(duration: 1800, text: $outcome->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $outcome->message, variant: 'danger'),
        };

        if ($outcome->success) {
            $this->addingAdvice = false;
            $this->addAdviceForm->reset();
            unset($this->notes, $this->selectedNote);
        }
    }
};
