<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use App\Models\Donation;
use Illuminate\Http\JsonResponse;

class DonationFeedController extends Controller
{
    /**
     * The current total raised and the amount of the most recently completed donation.
     *
     * Meant for external systems such as the event lighting, which poll this endpoint and react
     * when the id of the latest donation changes. The endpoint is public, so it never exposes donor details.
     */
    public function show(FundraisingTotal $total): JsonResponse
    {
        $latestDonation = Donation::query()->where('status', 'completed')
            ->latest('updated_at')->latest('id')
            ->first(['id', 'amount']);

        return response()->json([
            'raisedCents' => $total->currentRaisedCents(),
            'latestDonation' => $latestDonation ? [
                'id' => $latestDonation->id,
                'amountCents' => $latestDonation->amountCents(),
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }
}
