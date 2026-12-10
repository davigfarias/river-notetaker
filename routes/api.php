<?php

use App\Http\Controllers\Api\V1\ChapterController;
use App\Http\Controllers\Api\V1\ChapterStudyController;
use App\Http\Controllers\Api\V1\CitationController;
use App\Http\Controllers\Api\V1\ConceptController;
use App\Http\Controllers\Api\V1\ConceptDeckController;
use App\Http\Controllers\Api\V1\DisciplineController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\ExportFileController;
use App\Http\Controllers\Api\V1\HistoricalEventController;
use App\Http\Controllers\Api\V1\MindMapController;
use App\Http\Controllers\Api\V1\NoteAnnotationController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\OptionController;
use App\Http\Controllers\Api\V1\PastoralAdviceController;
use App\Http\Controllers\Api\V1\PlannerController;
use App\Http\Controllers\Api\V1\PlannerItemController;
use App\Http\Controllers\Api\V1\PrincipleController;
use App\Http\Controllers\Api\V1\PrincipleStudyController;
use App\Http\Controllers\Api\V1\PrincipleStudyReportController;
use App\Http\Controllers\Api\V1\PrincipleTopicController;
use App\Http\Controllers\Api\V1\QuestionController;
use App\Http\Controllers\Api\V1\ReadingNoteController;
use App\Http\Controllers\Api\V1\ReferenceGroupController;
use App\Http\Controllers\Api\V1\ReferenceMaterialController;
use App\Http\Controllers\Api\V1\ReferenceSearchController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WorkController;
use App\Http\Middleware\EnsureAdminToken;
use App\Http\Middleware\EnsureUserAccessToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('users', [UserController::class, 'store'])
        ->middleware(['throttle:admin', EnsureAdminToken::class])
        ->name('users.store');

    Route::post('sessions', [SessionController::class, 'store'])
        ->middleware('throttle:sessions')
        ->name('sessions.store');

    Route::get('exports/{export}/file', ExportFileController::class)
        ->middleware('signed')
        ->whereNumber('export')
        ->name('exports.file');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('sessions/current', [SessionController::class, 'show'])->name('sessions.current.show');
        Route::delete('sessions/current', [SessionController::class, 'destroy'])->name('sessions.current.destroy');

        Route::middleware(EnsureUserAccessToken::class)->group(function (): void {
            Route::get('search', [SearchController::class, 'index'])->name('search.index');

            Route::get('planners', [PlannerController::class, 'index'])->name('planners.index');
            Route::post('planners', [PlannerController::class, 'store'])->name('planners.store');
            Route::get('planners/{planner}', [PlannerController::class, 'show'])->whereNumber('planner')->name('planners.show');
            Route::patch('planners/{planner}', [PlannerController::class, 'update'])->whereNumber('planner')->name('planners.update');
            Route::delete('planners/{planner}', [PlannerController::class, 'destroy'])->whereNumber('planner')->name('planners.destroy');
            Route::get('planners/{planner}/library', [PlannerController::class, 'library'])->whereNumber('planner')->name('planners.library');
            Route::post('planners/{planner}/items', [PlannerItemController::class, 'store'])->whereNumber('planner')->name('planners.items.store');
            Route::patch('planner-items/{plannerItem}', [PlannerItemController::class, 'update'])->whereNumber('plannerItem')->name('planner-items.update');
            Route::delete('planner-items/{plannerItem}', [PlannerItemController::class, 'destroy'])->whereNumber('plannerItem')->name('planner-items.destroy');

            Route::get('principle-topics', [PrincipleTopicController::class, 'index'])->name('principle-topics.index');
            Route::post('principle-topics', [PrincipleTopicController::class, 'store'])->name('principle-topics.store');
            Route::get('principle-topics/{slug}', [PrincipleTopicController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('principle-topics.show');
            Route::post('principle-topics/{topic}/principles', [PrincipleController::class, 'store'])->whereNumber('topic')->name('principle-topics.principles.store');
            Route::post('principle-topics/{topic}/categories', [PrincipleController::class, 'storeCategory'])->whereNumber('topic')->name('principle-topics.categories.store');
            Route::patch('principles/{principle}', [PrincipleController::class, 'update'])->whereNumber('principle')->name('principles.update');
            Route::delete('principles/{principle}', [PrincipleController::class, 'destroy'])->whereNumber('principle')->name('principles.destroy');
            Route::patch('principles/{principle}/position', [PrincipleController::class, 'reorder'])->whereNumber('principle')->name('principles.position.update');
            Route::post('principles/{principle}/move', [PrincipleController::class, 'move'])->whereNumber('principle')->name('principles.move');
            Route::delete('principle-categories/{category}', [PrincipleController::class, 'destroyCategory'])->whereNumber('category')->name('principle-categories.destroy');
            Route::get('principle-study', [PrincipleStudyController::class, 'setup'])->name('principle-study.show');
            Route::post('principle-sessions', [PrincipleStudyController::class, 'store'])->name('principle-sessions.store');
            Route::get('principle-sessions/{session}', [PrincipleStudyController::class, 'show'])->whereNumber('session')->name('principle-sessions.show');
            Route::post('principle-sessions/{session}/answers', [PrincipleStudyController::class, 'answer'])->whereNumber('session')->name('principle-sessions.answers.store');
            Route::post('principle-sessions/{session}/finish', [PrincipleStudyController::class, 'finish'])->whereNumber('session')->name('principle-sessions.finish');
            Route::post('principle-attempts/{attempt}/evaluation', [PrincipleStudyController::class, 'retryEvaluation'])->whereNumber('attempt')->name('principle-attempts.evaluation.store');
            Route::post('principle-attempts/{attempt}/rating', [PrincipleStudyController::class, 'rate'])->whereNumber('attempt')->name('principle-attempts.rating.store');
            Route::get('reports/principles-to-study', [PrincipleStudyReportController::class, 'show'])->name('reports.principles-to-study.show');

            Route::get('exports', [ExportController::class, 'index'])->name('exports.index');
            Route::delete('exports/{export}', [ExportController::class, 'destroy'])->whereNumber('export')->name('exports.destroy');

            Route::get('options', [OptionController::class, 'index'])->name('options.index');

            Route::get('reference-materials', [ReferenceMaterialController::class, 'index'])->name('reference-materials.index');
            Route::post('reference-materials', [ReferenceMaterialController::class, 'store'])->name('reference-materials.store');
            Route::get('reference-materials/{referenceMaterial}', [WorkController::class, 'show'])->whereNumber('referenceMaterial')->name('reference-materials.show');
            Route::patch('reference-materials/{referenceMaterial}', [WorkController::class, 'update'])->whereNumber('referenceMaterial')->name('reference-materials.update');
            Route::put('reference-materials/{referenceMaterial}/reading', [WorkController::class, 'updateReading'])->whereNumber('referenceMaterial')->name('reference-materials.reading');
            Route::post('reference-materials/{referenceMaterial}/exports', [WorkController::class, 'export'])->whereNumber('referenceMaterial')->name('reference-materials.exports');
            Route::post('reference-materials/{referenceMaterial}/citations', [CitationController::class, 'store'])->whereNumber('referenceMaterial')->name('citations.store');
            Route::patch('citations/{citation}', [CitationController::class, 'update'])->whereNumber('citation')->name('citations.update');
            Route::delete('citations/{citation}', [CitationController::class, 'destroy'])->whereNumber('citation')->name('citations.destroy');
            Route::post('reference-materials/{referenceMaterial}/chapters', [ChapterController::class, 'store'])->whereNumber('referenceMaterial')->name('chapters.store');
            Route::patch('chapters/{chapter}', [ChapterController::class, 'update'])->whereNumber('chapter')->name('chapters.update');
            Route::delete('chapters/{chapter}', [ChapterController::class, 'destroy'])->whereNumber('chapter')->name('chapters.destroy');
            Route::post('chapters/{chapter}/questions', [QuestionController::class, 'store'])->whereNumber('chapter')->name('questions.store');
            Route::patch('questions/{question}', [QuestionController::class, 'update'])->whereNumber('question')->name('questions.update');
            Route::delete('questions/{question}', [QuestionController::class, 'destroy'])->whereNumber('question')->name('questions.destroy');
            Route::put('questions/{question}/position', [QuestionController::class, 'move'])->whereNumber('question')->name('questions.move');
            Route::put('reference-materials/{referenceMaterial}/takeaway', [ReadingNoteController::class, 'takeaway'])->whereNumber('referenceMaterial')->name('reference-materials.takeaway');
            Route::post('reference-materials/{referenceMaterial}/reading-notes', [ReadingNoteController::class, 'store'])->whereNumber('referenceMaterial')->name('reading-notes.store');
            Route::patch('reading-notes/{readingNote}', [ReadingNoteController::class, 'update'])->whereNumber('readingNote')->name('reading-notes.update');
            Route::delete('reading-notes/{readingNote}', [ReadingNoteController::class, 'destroy'])->whereNumber('readingNote')->name('reading-notes.destroy');
            Route::put('chapters/{chapter}/note', [ReadingNoteController::class, 'updateChapter'])->whereNumber('chapter')->name('chapters.note');
            Route::post('notes/{kind}/{id}/citations', [ReadingNoteController::class, 'promote'])->whereIn('kind', ['note', 'chapter'])->whereNumber('id')->name('notes.promote');
            Route::get('reference-materials/{referenceMaterial}/mind-map', [MindMapController::class, 'show'])->whereNumber('referenceMaterial')->name('mind-map.show');
            Route::put('reference-materials/{referenceMaterial}/mind-map', [MindMapController::class, 'update'])->whereNumber('referenceMaterial')->name('mind-map.update');
            Route::get('reference-materials/{referenceMaterial}/reviews', [ReviewController::class, 'index'])->whereNumber('referenceMaterial')->name('reviews.index');
            Route::post('reviews/{kind}/{id}/dismissal', [ReviewController::class, 'dismiss'])->whereIn('kind', ['note', 'chapter'])->whereNumber('id')->name('reviews.dismiss');
            Route::delete('reviews/{kind}/{id}/dismissal', [ReviewController::class, 'restore'])->whereIn('kind', ['note', 'chapter'])->whereNumber('id')->name('reviews.restore');
            Route::post('reviews/{kind}/{id}/quiz', [ReviewController::class, 'startQuiz'])->whereIn('kind', ['note', 'chapter'])->whereNumber('id')->name('reviews.quiz.start');
            Route::get('reviews/{kind}/{id}/quiz', [ReviewController::class, 'showQuiz'])->whereIn('kind', ['note', 'chapter'])->whereNumber('id')->name('reviews.quiz.show');
            Route::post('reviews/{kind}/{id}/attempts', [ReviewController::class, 'attempt'])->whereIn('kind', ['note', 'chapter'])->whereNumber('id')->name('reviews.attempts');
            Route::get('reference-materials/{referenceMaterial}/chapters/{chapter}/questions', [ChapterStudyController::class, 'questions'])->whereNumber(['referenceMaterial', 'chapter'])->name('chapters.questions');
            Route::get('reference-materials/{referenceMaterial}/chapters/{chapter}/results', [ChapterStudyController::class, 'results'])->whereNumber(['referenceMaterial', 'chapter'])->name('chapters.results');
            Route::get('reference-materials/{referenceMaterial}/chapters/{chapter}/study', [ChapterStudyController::class, 'study'])->whereNumber(['referenceMaterial', 'chapter'])->name('chapters.study');
            Route::post('questions/{question}/attempts', [ChapterStudyController::class, 'attempt'])->whereNumber('question')->name('questions.attempts.store');
            Route::get('reference-search/works', [ReferenceSearchController::class, 'works'])->name('reference-search.works');
            Route::get('reference-search/citations', [ReferenceSearchController::class, 'citations'])->name('reference-search.citations');
            Route::post('reference-search/exports', [ReferenceSearchController::class, 'export'])->name('reference-search.exports.store');
            Route::get('reference-groups', [ReferenceGroupController::class, 'index'])->name('reference-groups.index');
            Route::post('reference-groups', [ReferenceGroupController::class, 'store'])->name('reference-groups.store');
            Route::delete('reference-groups/{referenceGroup}', [ReferenceGroupController::class, 'destroy'])->whereNumber('referenceGroup')->name('reference-groups.destroy');
            Route::put('reference-groups/{referenceGroup}/materials/{referenceMaterial}', [ReferenceGroupController::class, 'attach'])->whereNumber(['referenceGroup', 'referenceMaterial'])->name('reference-groups.materials.attach');
            Route::delete('reference-groups/{referenceGroup}/materials/{referenceMaterial}', [ReferenceGroupController::class, 'detach'])->whereNumber(['referenceGroup', 'referenceMaterial'])->name('reference-groups.materials.detach');

            Route::get('historical-events', [HistoricalEventController::class, 'index'])->name('historical-events.index');
            Route::post('historical-events', [HistoricalEventController::class, 'store'])->name('historical-events.store');
            Route::patch('historical-events/{historicalEvent}', [HistoricalEventController::class, 'update'])->whereNumber('historicalEvent')->name('historical-events.update');
            Route::delete('historical-events/{historicalEvent}', [HistoricalEventController::class, 'destroy'])->whereNumber('historicalEvent')->name('historical-events.destroy');

            Route::get('pastoral-advices', [PastoralAdviceController::class, 'index'])->name('pastoral-advices.index');
            Route::post('pastoral-advices', [PastoralAdviceController::class, 'store'])->name('pastoral-advices.store');
            Route::patch('pastoral-advices/{pastoralAdvice}', [PastoralAdviceController::class, 'update'])->whereNumber('pastoralAdvice')->name('pastoral-advices.update');
            Route::get('pastoral-advice-categories', [PastoralAdviceController::class, 'categories'])->name('pastoral-advice-categories.index');

            Route::get('disciplines', [DisciplineController::class, 'index'])->name('disciplines.index');
            Route::post('disciplines', [DisciplineController::class, 'store'])->name('disciplines.store');
            Route::patch('disciplines/{discipline}', [DisciplineController::class, 'update'])->whereNumber('discipline')->name('disciplines.update');
            Route::delete('disciplines/{discipline}', [DisciplineController::class, 'destroy'])->whereNumber('discipline')->name('disciplines.destroy');
            Route::get('disciplines/{discipline}', [NoteController::class, 'discipline'])->whereNumber('discipline')->name('disciplines.show');
            Route::get('disciplines/{discipline}/notes', [NoteController::class, 'index'])->whereNumber('discipline')->name('disciplines.notes.index');
            Route::post('disciplines/{discipline}/notes', [NoteController::class, 'store'])->whereNumber('discipline')->name('disciplines.notes.store');
            Route::get('concepts/lookup', [NoteController::class, 'lookupConcept'])->name('concepts.lookup');
            Route::get('concepts', [ConceptController::class, 'index'])->name('concepts.index');
            Route::post('concepts', [ConceptController::class, 'store'])->name('concepts.store');
            Route::post('concepts/definitions', [ConceptController::class, 'define'])->middleware('throttle:10,1')->name('concepts.definitions.store');
            Route::get('concepts/{concept}', [ConceptController::class, 'show'])->whereNumber('concept')->name('concepts.show');
            Route::post('concepts/{concept}/related', [ConceptController::class, 'link'])->whereNumber('concept')->name('concepts.related.store');
            Route::delete('concepts/{concept}/related/{related}', [ConceptController::class, 'unlink'])->whereNumber(['concept', 'related'])->name('concepts.related.destroy');
            Route::get('concept-decks', [ConceptDeckController::class, 'index'])->name('concept-decks.index');
            Route::post('concept-decks', [ConceptDeckController::class, 'store'])->name('concept-decks.store');
            Route::get('concept-decks/{deck}', [ConceptDeckController::class, 'show'])->whereNumber('deck')->name('concept-decks.show');
            Route::patch('concept-decks/{deck}', [ConceptDeckController::class, 'update'])->whereNumber('deck')->name('concept-decks.update');
            Route::delete('concept-decks/{deck}', [ConceptDeckController::class, 'destroy'])->whereNumber('deck')->name('concept-decks.destroy');
            Route::post('concept-decks/{deck}/cards', [ConceptDeckController::class, 'addCards'])->whereNumber('deck')->name('concept-decks.cards.store');
            Route::patch('concept-decks/{deck}/cards', [ConceptDeckController::class, 'updateCards'])->whereNumber('deck')->name('concept-decks.cards.update');
            Route::delete('concept-decks/{deck}/cards', [ConceptDeckController::class, 'removeCards'])->whereNumber('deck')->name('concept-decks.cards.destroy');
            Route::get('concept-decks/{deck}/study', [ConceptDeckController::class, 'study'])->whereNumber('deck')->name('concept-decks.study.show');
            Route::post('concept-decks/{deck}/study/answers', [ConceptDeckController::class, 'answer'])->whereNumber('deck')->name('concept-decks.study.answers.store');
            Route::delete('concept-decks/{deck}/study/answers/{review}', [ConceptDeckController::class, 'undo'])->whereNumber(['deck', 'review'])->name('concept-decks.study.answers.destroy');
            Route::post('concept-decks/{deck}/cards/{card}/star', [ConceptDeckController::class, 'toggleStar'])->whereNumber(['deck', 'card'])->name('concept-decks.cards.star');
            Route::get('notes/{note}', [NoteController::class, 'show'])->whereNumber('note')->name('notes.show');
            Route::get('notes/{note}/markdown', [NoteController::class, 'markdown'])->whereNumber('note')->name('notes.markdown');
            Route::patch('notes/{note}', [NoteController::class, 'update'])->whereNumber('note')->name('notes.update');
            Route::post('notes/{note}/concepts', [NoteController::class, 'storeConcept'])->whereNumber('note')->name('notes.concepts.store');
            Route::patch('concepts/{concept}', [NoteController::class, 'updateConcept'])->whereNumber('concept')->name('concepts.update');
            Route::post('notes/{note}/pastoral-advices', [NoteController::class, 'storeAdvice'])->whereNumber('note')->name('notes.pastoral-advices.store');
            Route::post('disciplines/{discipline}/principle-topics', [NoteController::class, 'attachTopic'])->whereNumber('discipline')->name('disciplines.principle-topics.store');
            Route::delete('disciplines/{discipline}/principle-topics/{topic}', [NoteController::class, 'detachTopic'])->whereNumber(['discipline', 'topic'])->name('disciplines.principle-topics.destroy');
            Route::get('notes/{note}/linkable-principles', [NoteAnnotationController::class, 'linkablePrinciples'])->whereNumber('note')->name('notes.linkable-principles.index');
            Route::get('principles/{principle}', [NoteAnnotationController::class, 'showPrinciple'])->whereNumber('principle')->name('principles.show');
            Route::post('notes/{note}/principle-links', [NoteAnnotationController::class, 'storeLink'])->whereNumber('note')->name('notes.principle-links.store');
            Route::delete('principle-links/{link}', [NoteAnnotationController::class, 'destroyLink'])->whereNumber('link')->name('principle-links.destroy');
            Route::post('notes/{note}/comments', [NoteAnnotationController::class, 'storeComment'])->whereNumber('note')->name('notes.comments.store');
            Route::patch('comments/{comment}', [NoteAnnotationController::class, 'updateComment'])->whereNumber('comment')->name('comments.update');
            Route::delete('comments/{comment}', [NoteAnnotationController::class, 'destroyComment'])->whereNumber('comment')->name('comments.destroy');
            Route::get('notes/{note}/mind-map', [NoteAnnotationController::class, 'showMindMap'])->whereNumber('note')->name('notes.mind-map.show');
            Route::put('notes/{note}/mind-map', [NoteAnnotationController::class, 'updateMindMap'])->whereNumber('note')->name('notes.mind-map.update');
        });
    });
});
