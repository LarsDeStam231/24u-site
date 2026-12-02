<?php

namespace App\Http\Controllers;

use App\EventPageData;
use App\FundraisingTotal;
use App\StudentPageData;
use Illuminate\View\View;

class StudentParticipantsController extends Controller
{
    public function index(EventPageData $eventPageData, StudentPageData $students, FundraisingTotal $total): View
    {
        $pageData = $eventPageData->forPage('participants');
        $pageData['page']['students'] = $students->participants();
        $pageData['page']['studentRanking'] = $total->studentRanking(5);
        $pageData['links']['students'] = route('students.directory');
        $pageData['links']['studentRanking'] = route('students.ranking');

        return view('site', compact('pageData'));
    }
}
