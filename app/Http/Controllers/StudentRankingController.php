<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use Illuminate\Http\JsonResponse;

class StudentRankingController extends Controller
{
    public function index(FundraisingTotal $total): JsonResponse
    {
        return response()->json(['students' => $total->studentRanking(5)])
            ->header('Cache-Control', 'no-store');
    }
}
