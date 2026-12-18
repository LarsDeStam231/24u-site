<?php

namespace App\Http\Controllers;

use App\DonationPayments;
use App\EventPageData;
use App\FundraisingTotal;
use App\HarpyExpressSabotages;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Mollie\Api\Exceptions\MollieException;

class DonationController extends Controller
{
    public function index(EventPageData $eventPageData, FundraisingTotal $total): View
    {
        $pageData = $this->donationPageData($eventPageData);
        $pageData['page']['studentRanking'] = $total->studentRanking(5);
        $pageData['links']['studentRanking'] = route('students.ranking');

        return view('site', compact('pageData'));
    }

    public function total(FundraisingTotal $total): JsonResponse
    {
        return response()->json(['raisedCents' => $total->currentRaisedCents()])->header('Cache-Control', 'no-store');
    }

    /**
     * Register a pending donation and hand the donor over to the Mollie checkout.
     */
    public function store(Request $request, DonationPayments $payments, HarpyExpressSabotages $sabotages): JsonResponse
    {
        abort_if(config('event.event.donationsClosed'), 403, 'De donatieactie is afgelopen. Doneren is niet meer mogelijk.');
        abort_unless($payments->isConfigured(), 503, 'Online doneren is nog niet beschikbaar.');

        $limits = config('event.event.donation');
        $data = $request->validate([
            'amountCents' => ['required', 'integer', 'min:'.$limits['minCents'], 'max:'.$limits['maxCents']],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'message' => ['nullable', 'string', 'max:500'],
            'anonymous' => ['sometimes', 'boolean'],
            'coverTransactionCosts' => ['sometimes', 'boolean'],
            'student' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{64}$/'],
            'studentId' => ['nullable', 'integer', 'min:1', 'prohibits:student'],
            'sabotage' => ['nullable', 'string', Rule::in(array_column($sabotages->available(), 'key'))],
        ], [
            'amountCents.*' => 'Kies een bedrag tussen € '.$this->euros($limits['minCents']).' en € '.$this->euros($limits['maxCents']).'.',
            'name.*' => 'Vul je naam in.',
            'email.*' => 'Vul een geldig e-mailadres in.',
            'message.*' => 'Gebruik een bericht van maximaal 500 tekens.',
            'coverTransactionCosts.*' => 'Kies of je wilt bijdragen aan de transactiekosten.',
            'student.*' => 'Deze donatielink is ongeldig.',
            'studentId.*' => 'Kies een geldige student.',
            'sabotage.*' => 'Deze sabotage is niet beschikbaar. Kies een andere.',
        ]);

        $sabotage = $sabotages->find($data['sabotage'] ?? null);

        if ($sabotage && $data['amountCents'] < $sabotage['minCents']) {
            throw ValidationException::withMessages([
                'sabotage' => 'Voor '.$sabotage['name'].' doneer je minimaal € '.$this->euros($sabotage['minCents']).'.',
            ]);
        }

        $student = isset($data['student']) ? $this->studentFor($data['student']) : null;

        if (isset($data['studentId'])) {
            $student = User::query()->sponsorable()->find($data['studentId']);

            if (! $student) {
                throw ValidationException::withMessages(['studentId' => 'Deze student kan niet worden gesponsord. Kies een andere student.']);
            }
        }

        $donation = new Donation;
        $donation->donor_id = $this->donorFor(trim($data['name']), Str::lower($data['email']))->id;
        $donation->donor_name = trim($data['name']);
        $donation->message = $data['message'] ?? null;
        $donation->user_id = $student?->id;
        $donation->amount = number_format($data['amountCents'] / 100, 2, '.', '');
        $donation->transaction_fee_cents = $request->boolean('coverTransactionCosts') ? ($limits['transactionFeeCents'] ?? 0) : 0;
        $donation->is_anonymous = $request->boolean('anonymous');
        $donation->sabotage = $sabotage['key'] ?? null;
        $donation->status = 'pending';
        $donation->save();

        try {
            $checkoutUrl = $payments->start($donation);
        } catch (MollieException $exception) {
            report($exception);
            $checkoutUrl = null;
        }

        if (! $checkoutUrl) {
            $donation->status = 'failed';
            $donation->save();

            return response()->json(['message' => 'De betaling kon niet worden gestart. Probeer het later opnieuw.'], 502);
        }

        return response()->json(['checkoutUrl' => $checkoutUrl], 201);
    }

    /**
     * Show the donor the outcome of their payment after returning from Mollie.
     */
    public function show(Donation $donation, EventPageData $eventPageData, DonationPayments $payments): View
    {
        if ($donation->status === 'pending' && $donation->payment_id && $payments->isConfigured()) {
            $donation = rescue(fn (): ?Donation => $payments->sync($donation->payment_id), $donation) ?? $donation;
        }

        $pageData = $this->donationPageData($eventPageData);
        $pageData['page']['donationResult'] = [
            'status' => $donation->status,
            'amountCents' => $donation->amountCents(),
            'transactionFeeCents' => $donation->transaction_fee_cents,
            'totalAmountCents' => $donation->totalAmountCents(),
        ];

        return view('site', compact('pageData'));
    }

    private function studentFor(string $donationToken): User
    {
        $student = User::query()->sponsorable()->where('donation_token', $donationToken)->first();

        if (! $student) {
            throw ValidationException::withMessages(['student' => 'Deze donatielink is ongeldig.']);
        }

        return $student;
    }

    /** @return array<string, mixed> */
    private function donationPageData(EventPageData $eventPageData): array
    {
        $pageData = $eventPageData->forPage('donations');
        $pageData['page']['students'] = User::query()->sponsorable()->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $student): array => ['id' => $student->id, 'name' => trim($student->name)])
            ->all();
        $pageData['page']['sabotages'] = app(HarpyExpressSabotages::class)->available();

        return $pageData;
    }

    private function donorFor(string $name, string $email): Donor
    {
        $donor = Donor::query()->where('email', $email)->first();

        if ($donor) {
            return $donor;
        }

        $donor = new Donor;
        $donor->name = $name;
        $donor->email = $email;

        try {
            $donor->save();
        } catch (UniqueConstraintViolationException) {
            return Donor::query()->where('email', $email)->firstOrFail();
        }

        return $donor;
    }

    private function euros(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', '.');
    }
}
