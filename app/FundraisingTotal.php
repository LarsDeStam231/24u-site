<?php

namespace App;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class FundraisingTotal
{
    public function currentRaisedCents(): int
    {
        return Donation::completedAmountCents();
    }

    public function raisedCentsForStudent(User $student): int
    {
        return (int) round((float) $student->donations()->where('status', 'completed')->sum('amount') * 100);
    }

    /** @return list<array{id: int, name: string, rank: int, raisedCents: int}> */
    public function studentRanking(?int $limit = null): array
    {
        $students = User::query()->sponsorable()->select(['id', 'name'])
            ->addSelect(['raised_amount' => Donation::query()
                ->selectRaw('COALESCE(SUM(amount), 0)')
                ->whereColumn('user_id', (new User)->qualifyColumn('id'))
                ->where('status', 'completed'),
            ])
            ->orderByDesc('raised_amount')->orderBy('name')->orderBy('id');

        if ($limit !== null) {
            $students->whereHas('donations', fn (Builder $query): Builder => $query->where('status', 'completed'))
                ->limit($limit);
        }

        $ranking = [];
        $previousAmount = null;
        $rank = 0;

        foreach ($students->get() as $index => $student) {
            $raisedCents = (int) round((float) $student->raised_amount * 100);

            if ($raisedCents !== $previousAmount) {
                $rank = $index + 1;
            }

            $ranking[] = ['id' => $student->id, 'name' => trim($student->name), 'rank' => $rank, 'raisedCents' => $raisedCents];
            $previousAmount = $raisedCents;
        }

        return $ranking;
    }
}
