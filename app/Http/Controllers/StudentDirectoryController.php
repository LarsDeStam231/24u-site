<?php

namespace App\Http\Controllers;

use App\StudentPageData;
use Illuminate\Http\JsonResponse;

class StudentDirectoryController extends Controller
{
    public function index(StudentPageData $pages): JsonResponse
    {
        return response()->json(['students' => $pages->participants()])
            ->header('Cache-Control', 'no-store');
    }
}
