<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use App\Models\Donation;
use Illuminate\Http\JsonResponse;

class DonationFeedController extends Controller
{
    /**
     * The number of completed donations, the total raised and the most recently completed donations.
     *
     * Meant for external systems such as the event lighting, which poll this endpoint and react
     * when the id of the latest donation changes. Donor names of anonymous donations are hidden.
     */
    public function show(FundraisingTotal $total): JsonResponse
    {
        $recentDonations = Donation::query()->where('status', 'completed')
            ->with(['donor:id,name', 'student:id,name'])
            ->latest('updated_at')->latest('id')
            ->limit(10)->get()
            ->map(fn (Donation $donation): array => $this->donationData($donation))
            ->all();

        return response()->json([
            'donationCount' => Donation::query()->where('status', 'completed')->count(),
            'raisedCents' => $total->currentRaisedCents(),
            'latestDonation' => $recentDonations[0] ?? null,
            'recentDonations' => $recentDonations,
        ])->header('Cache-Control', 'no-store');
    }

    /** @return array{id: int, amountCents: int, donorName: ?string, studentId: ?int, studentName: ?string, completedAt: ?string} */
    private function donationData(Donation $donation): array
    {
        return [
            'id' => $donation->id,
            'amountCents' => $donation->amountCents(),
            'donorName' => $donation->is_anonymous ? null : $donation->donor?->name,
            'studentId' => $donation->student?->id,
            'studentName' => $donation->student?->name,
            'completedAt' => $donation->updated_at?->toIso8601String(),
        ];
    }
}
