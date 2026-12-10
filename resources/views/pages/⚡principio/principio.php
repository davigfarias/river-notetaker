<?php

use App\Actions\AddConceptPrinciple;
use App\Actions\AddTextPrinciple;
use App\Actions\CreatePrincipleCategory;
use App\Actions\DeletePrinciple;
use App\Actions\DeletePrincipleCategory;
use App\Actions\GetPrincipleTopic;
use App\Actions\GetPrincipleTopics;
use App\Actions\MovePrincipleToTopic;
use App\Actions\ReorderPrinciple;
use App\Actions\SearchConcept;
use App\Actions\UpdatePrincipleText;
use App\DTO\PrincipleTextForm;
use App\DTO\PrincipleTopicForm;
use App\Enums\PrincipleType;
use App\Models\Concepts;
use App\Models\PrincipleTopic;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Princípios')] #[Lazy] class extends Component
{
    public string $slug;

    public string $conceptSearch = '';

    public ?int $selectedConceptId = null;

    public PrincipleTextForm $textForm;

    public PrincipleTopicForm $categoryForm;

    public bool $addingText = false;

    public ?int $editingPrincipleId = null;

    public ?int $deletingPrincipleId = null;

    public ?int $deletingCategoryId = null;

    public ?int $movingPrincipleId = null;

    public ?int $targetTopicId = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;

        abort_if($this->fetch() === null, 404);
    }

    #[Computed]
    public function topic(): ?PrincipleTopic
    {
        return $this->fetch();
    }

    private function fetch(): ?PrincipleTopic
    {
        return app(GetPrincipleTopic::class)->handle($this->slug)->data;
    }

    /**
     * Domínio por nível de Bloom e próxima revisão de cada princípio do tema, para o token atual.
     *
     * @return array<int, array{levels: array<string, float|null>, dueAt: \Carbon\CarbonImmutable|null}>
     */
    #[Computed]
    public function mastery(): array
    {
        $ids = $this->topic?->principles->map(fn (\App\Models\Principle $p): int => $p->id)->values()->all() ?? [];

        return app(\App\Actions\GetPrincipleMastery::class)->handle((int) session('access_token_id'), $ids);
    }

    /**
     * @return Collection<int, \App\DTO\ConceptsDTO>
     */
    #[Computed]
    public function conceptResults(): Collection
    {
        if (blank($this->conceptSearch)) {
            return collect();
        }

        return app(SearchConcept::class)->handle($this->conceptSearch)->data;
    }

    #[Computed]
    public function selectedConcept(): ?Concepts
    {
        return $this->selectedConceptId ? Concepts::find($this->selectedConceptId) : null;
    }

    public function selectConcept(int $id): void
    {
        $this->selectedConceptId = $id;
    }

    public function addConcept(AddConceptPrinciple $action): void
    {
        if (! $this->selectedConceptId) {
            return;
        }

        $check = $action->handle($this->topic->id, $this->selectedConceptId);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        if ($check->success) {
            $this->reset('conceptSearch', 'selectedConceptId');
            $this->modal('add-concept-principle')->close();
            unset($this->topic);
        }
    }

    public function startAddingText(): void
    {
        $this->editingPrincipleId = null;
        $this->textForm->reset();
        $this->addingText = true;
    }

    public function cancelAddingText(): void
    {
        $this->addingText = false;
        $this->textForm->reset();
    }

    public function addText(AddTextPrinciple $action): void
    {
        $this->textForm->validate();

        $check = $action->handle($this->topic->id, $this->textForm->title, $this->textForm->body);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        if ($check->success) {
            $this->textForm->reset();
            $this->addingText = false;
            unset($this->topic);
        }
    }

    public function startEditingText(int $principleId): void
    {
        $principle = $this->topic->principles->firstWhere('id', $principleId);

        if (! $principle || $principle->type !== PrincipleType::Text) {
            return;
        }

        $this->addingText = false;
        $this->textForm->title = $principle->title;
        $this->textForm->body = $principle->body;
        $this->editingPrincipleId = $principleId;
    }

    public function cancelEditingText(): void
    {
        $this->editingPrincipleId = null;
        $this->textForm->reset();
    }

    public function updateText(UpdatePrincipleText $action): void
    {
        $this->textForm->validate();

        $check = $action->handle((int) $this->editingPrincipleId, $this->textForm->title, $this->textForm->body);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        if ($check->success) {
            $this->textForm->reset();
            $this->editingPrincipleId = null;
            unset($this->topic);
        }
    }

    public function movePrinciple(ReorderPrinciple $action, int $principleId, int $position, int|string|null $categoryId = null): void
    {
        $principle = $this->topic->principles->firstWhere('id', $principleId);
        $categoryId = filled($categoryId) ? (int) $categoryId : null;

        if (! $principle || $position < 0 || ($categoryId !== null && ! $this->topic->categories->contains('id', $categoryId))) {
            return;
        }

        $check = $action->handle($this->topic, $principle, $position, $categoryId);

        if (! $check->success) {
            Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger');
        }

        unset($this->topic);
    }

    public function createCategory(CreatePrincipleCategory $action): void
    {
        $this->categoryForm->validate();

        $check = $action->handle($this->topic, $this->categoryForm->title);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        if ($check->success) {
            $this->categoryForm->reset();
            $this->modal('add-category')->close();
            unset($this->topic);
        }
    }

    public function confirmDeleteCategory(int $categoryId): void
    {
        $this->deletingCategoryId = $categoryId;
        $this->modal('delete-category')->show();
    }

    public function deleteCategory(DeletePrincipleCategory $action): void
    {
        if ($this->deletingCategoryId === null) {
            return;
        }

        $check = $action->handle($this->deletingCategoryId);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        $this->modal('delete-category')->close();
        $this->deletingCategoryId = null;
        unset($this->topic);
    }

    /**
     * @return Collection<int, PrincipleTopic>
     */
    #[Computed]
    public function otherTopics(): Collection
    {
        return app(GetPrincipleTopics::class)->handle()->data->where('id', '!=', $this->topic->id)->values();
    }

    public function confirmMovePrinciple(int $principleId): void
    {
        $this->movingPrincipleId = $principleId;
        $this->targetTopicId = $this->otherTopics->first()?->id;
        $this->modal('move-principle')->show();
    }

    public function movePrincipleToTopic(MovePrincipleToTopic $action): void
    {
        $principle = $this->topic->principles->firstWhere('id', $this->movingPrincipleId);
        $target = $this->otherTopics->firstWhere('id', $this->targetTopicId);

        if (! $principle || ! $target) {
            Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: 'Selecione o tema de destino.', variant: 'danger');

            return;
        }

        $check = $action->handle($principle, $target);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        if ($check->success) {
            $this->modal('move-principle')->close();
            $this->reset('movingPrincipleId', 'targetTopicId');
            unset($this->topic);
        }
    }

    public function confirmDeletePrinciple(int $principleId): void
    {
        $this->deletingPrincipleId = $principleId;
        $this->modal('delete-principle')->show();
    }

    public function deletePrinciple(DeletePrinciple $action): void
    {
        if ($this->deletingPrincipleId === null) {
            return;
        }

        $check = $action->handle($this->deletingPrincipleId);

        match ($check->success) {
            true => Flux::toast(duration: 1800, text: $check->message, variant: 'success'),
            false => Flux::toast(duration: 1800, heading: 'Ocorreu um erro', text: $check->message, variant: 'danger'),
        };

        $this->modal('delete-principle')->close();
        $this->deletingPrincipleId = null;
        unset($this->topic);
    }
};
