<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use App\Models\Donation;
use Illuminate\Http\JsonResponse;

class DonationFeedController extends Controller
{
    /**
     * The current total raised and the amount of the most recently completed donation, both in euros.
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
            'raisedEuros' => $this->euros($total->currentRaisedCents()),
            'latestDonation' => $latestDonation ? [
                'id' => $latestDonation->id,
                'amountEuros' => $this->euros($latestDonation->amountCents()),
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Format cents as euros with exactly two decimals, such as "25.00".
     */
    private function euros(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
