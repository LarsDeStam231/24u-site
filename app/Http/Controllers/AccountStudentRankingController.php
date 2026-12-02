<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AccountStudentRankingController extends Controller
{
    public function index(FundraisingTotal $total): JsonResponse
    {
        Gate::authorize('view-student-ranking');

        return response()->json(['students' => $total->studentRanking()])
            ->header('Cache-Control', 'no-store');
    }
}
