<?php

namespace App\Http\Controllers;

use App\EventPageData;
use App\Models\Donation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

class PublicDonationController extends Controller
{
    public function index(EventPageData $eventPageData): Response
    {
        $pageData = $eventPageData->forPage('donation-wall');
        $pageData['page']['publicDonations'] = $this->donations()->toArray();
        $pageData['links']['publicDonationFeed'] = route('donations.public.feed');
        $pageData['links']['donationOverlay'] = route('donations.overlay');

        return response()->view('site', compact('pageData'))->header('Cache-Control', 'no-store');
    }

    public function feed(): JsonResponse
    {
        return response()->json($this->donations())->header('Cache-Control', 'no-store');
    }

    public function overlay(EventPageData $eventPageData): Response
    {
        $pageData = $eventPageData->forPage('donation-wall');
        $pageData['page']['name'] = 'donation-overlay';
        $pageData['page']['documentTitle'] = 'Donaties — Livestream-overlay';
        $pageData['page']['canonical'] = route('donations.overlay');
        $pageData['links']['publicDonationFeed'] = route('donations.public.feed');

        return response()->view('site', compact('pageData'))->header('Cache-Control', 'no-store');
    }

    /** @return LengthAwarePaginator<int, array{id: int, name: string, amountCents: int, message: ?string}> */
    private function donations(): LengthAwarePaginator
    {
        return Donation::query()
            ->where('status', 'completed')
            ->where('is_anonymous', false)
            ->with('donor:id,name')
            ->orderByDesc('id')
            ->paginate(24, ['id', 'donor_id', 'donor_name', 'amount', 'message'])
            ->withPath(route('donations.public.feed'))
            ->through(fn (Donation $donation): array => [
                'id' => $donation->id,
                'name' => $donation->donor_name ?? $donation->donor->name,
                'amountCents' => $donation->amountCents(),
                'message' => $donation->message,
            ]);
    }
}
