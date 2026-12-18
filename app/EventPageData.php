<?php

namespace App;

use App\Models\FundraisingChallenge;
use App\Models\ProgramItem;
use App\Models\Sponsor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class EventPageData
{
    public function __construct(
        private Request $request,
        private ChallengeLadder $challengeLadder,
        private FundraisingTotal $fundraisingTotal,
        private DonationPayments $donationPayments,
    ) {}

    /**
     * @return array{page: array<string, string>, event: array<string, mixed>, navigation: list<array{label: string, href: string, route: string}>, accountNavigation: list<array{label: string, href: string, route: string}>, socials: list<array{label: string, icon: string, href: string}>, links: array<string, string>, currentRoute: string}
     */
    public function forPage(string $pageName): array
    {
        $event = config('event.event');
        $pages = config('event.pages');

        if ($event['donationsClosed']) {
            $pages = array_map(fn (array $definition): array => [...$definition, ...($definition['closed'] ?? [])], $pages);
        }

        $page = $pages[$pageName];

        if (Schema::hasTable('program_items')) {
            $programItems = ProgramItem::query()->orderBy('sort_order')->orderBy('id')->get();

            if ($programItems->isNotEmpty()) {
                $event['schedule'] = $programItems->map(fn (ProgramItem $item): array => [
                    'id' => $item->slug,
                    'date' => $item->event_date->format('Y-m-d'),
                    'time' => $item->time_range,
                    'title' => $item->title,
                    'description' => $item->description,
                    'responsible' => $item->responsible,
                    'presenter' => $item->presenter,
                    'production' => $item->production,
                    'materials' => $item->materials,
                    'donationChallenge' => $item->donation_challenge,
                ])->all();
            }
        }

        if (Schema::hasTable('fundraising_challenges')) {
            $fundraisingChallenges = FundraisingChallenge::query()->orderBy('amount_cents')->get();

            if ($fundraisingChallenges->isNotEmpty()) {
                $event['challenges'] = $fundraisingChallenges->map(fn (FundraisingChallenge $challenge): array => [
                    'amountCents' => $challenge->amount_cents,
                    'name' => $challenge->name,
                    'description' => $challenge->description,
                ])->all();
            }
        }

        $event['challenges'] = $this->challengeLadder->build($event['challenges']);
        $event['fundraising']['raisedCents'] = $this->fundraisingTotal->currentRaisedCents();

        $event['images'] = array_map(fn (string $path): string => asset($path), $event['images']);

        if (Schema::hasTable('sponsor')) {
            $sponsors = Sponsor::query()
                ->orderBy('company_name')
                ->orderBy('id')
                ->get(['company_name', 'sponsorship_type', 'logo_path', 'website_url'])
                ->groupBy('sponsorship_type');

            foreach ($event['sponsorTiers'] as $index => $tier) {
                $event['sponsorTiers'][$index]['sponsors'] = $sponsors->get($tier['id'], collect())
                    ->map(fn (Sponsor $sponsor): array => ['name' => $sponsor->company_name, 'url' => $sponsor->website_url, 'logo' => $sponsor->logoUrl()])
                    ->values()
                    ->all();
            }
        }

        $navigation = [];
        $links = [];

        foreach ($pages as $name => $definition) {
            $links[$name] = route($definition['route']);
            $navigation[] = ['label' => $definition['label'], 'href' => $links[$name], 'route' => $definition['route']];
        }

        $links['account'] = route('account.index');
        $links['login'] = route('login');
        $links['passwordLogin'] = route('login');
        $links['qrLogin'] = route('qr.login');
        $links['registration'] = route('registration.create');
        $links['donationTotal'] = route('donations.total');

        if (! $event['donationsClosed'] && $this->donationPayments->isConfigured()) {
            $links['donationStore'] = route('donations.store');
        }

        $accountRoutes = $this->request->user()
            ? ['account.index' => 'Mijn account']
            : ['login' => 'Inloggen', 'registration.create' => 'Registreren'];
        $accountNavigation = [];

        foreach ($accountRoutes as $route => $label) {
            $accountNavigation[] = ['label' => $label, 'href' => route($route), 'route' => $route];
        }

        return [
            'page' => [
                'name' => $pageName,
                'heading' => $page['heading'],
                'description' => $page['description'],
                'documentTitle' => $page['label'].' — '.$event['name'],
                'canonical' => $links[$pageName],
            ],
            'event' => $event,
            'navigation' => $navigation,
            'accountNavigation' => $accountNavigation,
            'socials' => config('event.socials'),
            'links' => $links,
            'currentRoute' => $this->request->route()->getName(),
        ];
    }
}
