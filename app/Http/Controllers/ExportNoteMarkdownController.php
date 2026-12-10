<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Notes;
use App\Support\NoteMarkdown;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportNoteMarkdownController extends Controller
{
    public function __invoke(Request $request, Notes $note): StreamedResponse
    {
        abort_unless(
            (int) $note->access_token_id === (int) $request->session()->get('access_token_id'),
            403,
        );

        $markdown = NoteMarkdown::from($note);

        return response()->streamDownload(
            fn () => print $markdown,
            Str::slug($note->title ?: 'nota').'.md',
            ['Content-Type' => 'text/markdown; charset=utf-8'],
        );
    }
}
