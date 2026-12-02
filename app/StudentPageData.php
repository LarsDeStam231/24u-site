<?php

namespace App;

use App\Models\User;

class StudentPageData
{
    public function __construct(private FundraisingTotal $fundraisingTotal) {}

    /** @return array{id: int, name: string, bio: string, theme: string, url: ?string} */
    public function profile(User $student): array
    {
        $name = trim($student->name ?? '');
        $themes = config('event.event.studentPageThemes');

        return [
            'id' => $student->id,
            'name' => $name,
            'bio' => $student->bio ?? '',
            'theme' => array_key_exists($student->page_theme ?? '', $themes) ? $student->page_theme : 'rose',
            'url' => $name !== '' ? route('students.show', $student) : null,
        ];
    }

    /** @return list<array{id: int, name: string, bio: string, theme: string, url: ?string, raisedCents: int}> */
    public function participants(): array
    {
        $totals = array_column($this->fundraisingTotal->studentRanking(), 'raisedCents', 'id');

        return User::query()->sponsorable()->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'bio', 'page_theme'])
            ->map(fn (User $student): array => [
                ...$this->profile($student),
                'raisedCents' => $totals[$student->id] ?? 0,
            ])->all();
    }
}
