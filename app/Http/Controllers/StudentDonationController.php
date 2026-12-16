<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use App\HarpyExpressSabotages;
use App\Models\User;
use App\QrPageData;
use App\StudentPageData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentDonationController extends Controller
{
    public function show(User $student, Request $request, QrPageData $pages, StudentPageData $studentPages, FundraisingTotal $total, HarpyExpressSabotages $sabotages): View
    {
        $this->ensureSponsorable($student);

        return $pages->render('donation', 'Steun '.$student->name, [
            'studentName' => $student->name,
            'studentToken' => $request->routeIs('students.donation') ? $student->donation_token : null,
            'studentId' => $student->id,
            'studentPage' => $studentPages->profile($student),
            'personalFundraising' => [
                'goalCents' => $student->fundraisingGoalCents(),
                'raisedCents' => $total->raisedCentsForStudent($student),
            ],
            'personalDonationTotalUrl' => route('students.donations.total', $student),
            'donateUrl' => config('event.event.foundation.donateUrl'),
            'rankingAvailable' => false,
            'sabotages' => $sabotages->available(),
        ]);
    }

    public function total(User $student, FundraisingTotal $total): JsonResponse
    {
        $this->ensureSponsorable($student);

        return response()->json(['raisedCents' => $total->raisedCentsForStudent($student)])
            ->header('Cache-Control', 'no-store');
    }

    private function ensureSponsorable(User $student): void
    {
        abort_unless($student->isApproved() && $student->role === 'student' && trim($student->name ?? '') !== '', 404);
    }
}
