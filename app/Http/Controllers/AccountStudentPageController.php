<?php

namespace App\Http\Controllers;

use App\StudentPageData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountStudentPageController extends Controller
{
    public function update(Request $request, StudentPageData $pages): JsonResponse
    {
        $student = $request->user();
        abort_unless($student->role === 'student', 403);

        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(array_keys(config('event.event.studentPageThemes')))],
            'bio' => ['present', 'nullable', 'string', 'max:1000'],
        ], [
            'theme.*' => 'Kies een van de beschikbare paginakleuren.',
            'bio.*' => 'Schrijf een bio van maximaal 1.000 tekens.',
        ]);

        $student->page_theme = $data['theme'];
        $student->bio = $data['bio'];
        $student->save();

        return response()->json([
            'message' => 'Je pagina is aangepast.',
            'studentPage' => $pages->profile($student),
        ]);
    }
}
