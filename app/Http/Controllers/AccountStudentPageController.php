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

        $minGoalCents = (int) config('event.event.studentFundraising.minGoalCents');

        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(array_keys(config('event.event.studentPageThemes')))],
            'customColor' => ['sometimes', 'nullable', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'goalCents' => ['sometimes', 'required', 'integer', 'min:'.$minGoalCents, 'max:4294967295'],
            'bio' => ['present', 'nullable', 'string', 'max:1000'],
        ], [
            'theme.*' => 'Kies een van de beschikbare paginakleuren.',
            'customColor.*' => 'Vul een geldige kleurcode in, bijvoorbeeld #3b82f6.',
            'goalCents.*' => 'Vul een streefbedrag in tussen € '.number_format($minGoalCents / 100, 2, ',', '.').' en € 42.949.672,95, met maximaal twee decimalen.',
            'bio.*' => 'Schrijf een bio van maximaal 1.000 tekens.',
        ]);

        $student->page_theme = $data['theme'];
        $student->bio = $data['bio'];

        if (array_key_exists('customColor', $data)) {
            $student->page_color = isset($data['customColor']) ? strtolower($data['customColor']) : null;
        }

        if (array_key_exists('goalCents', $data)) {
            $student->fundraising_goal_cents = $data['goalCents'];
        }

        $student->save();

        return response()->json([
            'message' => 'Je pagina is aangepast.',
            'studentPage' => $pages->profile($student),
        ]);
    }
}
