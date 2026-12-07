<?php

namespace App\Http\Controllers;

use App\FundraisingTotal;
use App\Models\User;
use App\QrCredentials;
use App\QrImage;
use App\QrPageData;
use App\StudentPageData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QrAccountController extends Controller
{
    public function index(Request $request, QrPageData $pages, QrCredentials $credentials, QrImage $images, FundraisingTotal $total, StudentPageData $studentPages): View
    {
        $user = $request->user();
        $codes = $credentials->publicCodes($user);
        $shareableCodes = [];
        $flyer = $user->role === 'student' && $user->name && isset($codes['donation'])
            ? ['templateUrl' => asset('assets/event/Flyer 2026 stream.png'), 'donationCode' => $codes['donation']]
            : null;

        if (in_array($user->role, ['student', 'vrijwilliger', 'organisatie'], true)) {
            $shareableCodes = $credentials->shareableCodes();
            unset($codes['donation']);
        }

        return $pages->render('account', 'Mijn account', [
            'account' => ['name' => $user->name, 'email' => $user->email, 'role' => $user->role,
            'isPresent' => $user->is_present, 'studentNumber' => $user->student_number,
            'discordCode' => $credentials->ensureDiscordCode($user), 
            'discordLinked' => $user->discord_user_id !== null],
            'codes' => $codes,
            'shareableCodes' => $shareableCodes,
            'flyer' => $flyer,
            'studentPage' => $user->role === 'student' ? $studentPages->profile($user) : null,
            'studentPageThemes' => config('event.event.studentPageThemes'),
            'personalFundraising' => $user->role === 'student' ? [
                'goalCents' => $user->fundraisingGoalCents(),
                'raisedCents' => $total->raisedCentsForStudent($user),
            ] : null,
            'history' => DB::table('attendance_logs')->where('user_id', $user->id)->orderByDesc('id')
                ->limit(50)->get(['action', 'created_at'])->all(),
            'canManage' => Gate::allows('manage-qr-accounts'),
            'canScan' => Gate::allows('scan-attendance'),
        ]);
    }

    public function donationTotal(Request $request, FundraisingTotal $total): JsonResponse
    {
        abort_unless($request->user()->role === 'student', 403);

        return response()->json(['raisedCents' => $total->raisedCentsForStudent($request->user())])
            ->header('Cache-Control', 'no-store');
    }

    public function requests(Request $request): JsonResponse
    {
        Gate::authorize('manage-qr-accounts');
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ], [
            'search.*' => 'Zoek op naam of studentnummer met maximaal 255 tekens.',
        ]);
        $search = trim($data['search'] ?? '');
        $query = User::query();

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->whereLike('name', '%'.$search.'%')
                    ->orWhereLike('student_number', '%'.$search.'%');
            });
        }

        $users = $query->orderBy('id')
            ->paginate(25, ['id', 'name', 'email', 'student_number', 'role', 'registration_status'])
            ->withQueryString();
        $users->through(fn (User $user): array => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'studentNumber' => $user->student_number,
            'role' => $user->role, 'registration_status' => $user->registration_status,
            'approveUrl' => route('account.approve', $user), 'inviteUrl' => route('account.invite', $user),
        ]);

        return response()->json($users);
    }

    public function update(Request $request, User $user, QrCredentials $credentials): JsonResponse
    {
        Gate::authorize('manage-qr-accounts');
        $data = $request->validate([
            'role' => ['required', Rule::in(User::ROLES)],
            'status' => ['required', Rule::in(['approved', 'rejected'])],
        ]);
        abort_if($user->is($request->user()), 422, 'Je kunt je eigen beheerdersaccount hier niet wijzigen.');
        $user->role = $data['role'];
        $user->registration_status = $data['status'];
        $user->save();
        if ($user->isApproved()) {
            $credentials->invite($user);
        } else {
            Cache::forget('qr:activation:'.$user->id);
        }

        return response()->json(['message' => $user->isApproved() ? 'Goedgekeurd en activatiemail verstuurd.' : 'Aanvraag afgewezen.']);
    }

    public function invite(User $user, QrCredentials $credentials): JsonResponse
    {
        Gate::authorize('manage-qr-accounts');
        $credentials->invite($user);

        return response()->json(['message' => 'Activatiemail verstuurd. Bestaande QR-codes blijven geldig tot de link wordt gebruikt.']);
    }

    public function inviteSelected(Request $request, QrCredentials $credentials): JsonResponse
    {
        Gate::authorize('manage-qr-accounts');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:25'], 'ids.*' => ['required', 'integer', 'distinct']]);
        $users = User::query()->whereIn('id', $data['ids'])->where('role', 'student')->where('registration_status', 'approved')->get();
        abort_unless($users->count() === count($data['ids']), 422, 'Selecteer alleen goedgekeurde studenten.');
        foreach ($users as $user) {
            $credentials->invite($user);
        }

        return response()->json(['message' => $users->count().' activatiemails verstuurd.']);
    }
}
