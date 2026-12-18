<?php

return [
    /*
     * Harpy Express: the Minecraft murder mystery that viewers can sabotage by donating.
     *
     * Each sabotage has a unique key, a name and description for the donation form, the minimum
     * donation in cents and the console command that is sent to the exaroton server once the
     * donation is paid. With "quantity", the command gets a number appended: one "multiplier" for
     * every "perCents" donated, up to "max". The form only offers sabotages once
     * services.exaroton.api_key and server_id are configured.
     */
    'harpyExpress' => [
        'name' => 'Harpy Express',
        'sabotages' => [
            [
                'key' => 'moneykillers', 'name' => 'Geld voor de killers', 'minCents' => 500,
                'description' => 'Alle killers krijgen geld: 50 voor elke € 5 die je doneert.',
                'command' => 'hac moneykillers', 'quantity' => ['perCents' => 500, 'multiplier' => 50, 'max' => null],
            ],
            [
                'key' => 'psychorandom', 'name' => 'Psycho-killer', 'minCents' => 2500, // TODO: confirm the price.
                'description' => 'Een willekeurige killer wordt psycho en kan in korte tijd meerdere passagiers vermoorden.',
                'command' => 'hac psychorandom',
            ],
            [
                'key' => 'blackout', 'name' => 'Blackout', 'minCents' => 1000, // TODO: confirm the price.
                'description' => 'De lichten in de trein gaan uit.',
                'command' => 'hac blackout',
            ],
            [
                'key' => 'poisonplate', 'name' => 'Vergiftigd bord', 'minCents' => 500,
                'description' => 'Vergiftigt een willekeurig voedselbord in de trein. € 5 per bord, maximaal 6 borden.',
                'command' => 'hac poisonplate', 'quantity' => ['perCents' => 500, 'multiplier' => 1, 'max' => 6],
            ],
            [
                'key' => 'scorpion', 'name' => 'Schorpioen in bed', 'minCents' => 500,
                'description' => 'Verstopt een schorpioen in een willekeurig bed in de trein. € 5 per schorpioen, maximaal 14.',
                'command' => 'hac scorpion', 'quantity' => ['perCents' => 500, 'multiplier' => 1, 'max' => 14],
            ],
        ],
    ],

    'event' => [
        'name' => 'DCTerra 24 Uur Live',
        'publicUrl' => 'https://dcterralivestream.nl',
        'year' => 2026,
        'title' => ['24 UUR SAMEN.', '1 GOED DOEL.'],
        'introduction' => 'Studenten, docenten en sponsoren komen samen voor Wensstichting Drenthe. 24 uur lang gaming, challenges en entertainment — allemaal voor een goed doel.',
        'startsAt' => '2026-12-16T10:00:00+01:00',
        'endsAt' => '2026-12-17T10:00:00+01:00',
        'location' => ['name' => 'DCTerra', 'street' => 'Van Schaikweg 98', 'city' => 'Emmen', 'postcode' => '7811 KL'],
        'email' => '24uurlive@dcterra.nl',
        'images' => [
            'brand' => 'assets/event/dcterra-logo.svg',
            'hero' => 'assets/event/studio-hero.jpg',
            'livestream' => 'assets/event/studio-live.jpg',
            'foundation' => 'assets/event/wensstichting-drenthe-officieel.png',
        ],
        'foundation' => [
            'name' => 'Wensstichting Drenthe',
            'url' => 'https://wensstichtingdrenthe.nl/',
            'donateUrl' => 'https://wensstichtingdrenthe.nl/doneren',
            'description' => 'Samen wensen mogelijk maken voor kinderen en gezinnen in Drenthe.',
        ],
        'fundraising' => ['goalCents' => 1000000],
        'studentFundraising' => ['goalCents' => 50000, 'minGoalCents' => 50000],
        'studentPageThemes' => [
            'rose' => ['label' => 'Framboos', 'accent' => '#e11d48', 'tint' => '#fff1f2'],
            'red' => ['label' => 'Rood', 'accent' => '#ef4444', 'tint' => '#fef2f2'],
            'orange' => ['label' => 'Oranje', 'accent' => '#f97316', 'tint' => '#fff7ed'],
            'amber' => ['label' => 'Amber', 'accent' => '#f59e0b', 'tint' => '#fffbeb'],
            'yellow' => ['label' => 'Geel', 'accent' => '#facc15', 'tint' => '#fefce8'],
            'lime' => ['label' => 'Limoen', 'accent' => '#84cc16', 'tint' => '#f7fee7'],
            'green' => ['label' => 'Groen', 'accent' => '#22c55e', 'tint' => '#f0fdf4'],
            'emerald' => ['label' => 'Smaragd', 'accent' => '#10b981', 'tint' => '#ecfdf5'],
            'teal' => ['label' => 'Turquoise', 'accent' => '#14b8a6', 'tint' => '#f0fdfa'],
            'cyan' => ['label' => 'Cyaan', 'accent' => '#06b6d4', 'tint' => '#ecfeff'],
            'sky' => ['label' => 'Hemelsblauw', 'accent' => '#38bdf8', 'tint' => '#f0f9ff'],
            'blue' => ['label' => 'Blauw', 'accent' => '#3b82f6', 'tint' => '#eff6ff'],
            'indigo' => ['label' => 'Indigo', 'accent' => '#4f46e5', 'tint' => '#eef2ff'],
            'violet' => ['label' => 'Lavendel', 'accent' => '#a78bfa', 'tint' => '#f5f3ff'],
            'purple' => ['label' => 'Paars', 'accent' => '#a855f7', 'tint' => '#faf5ff'],
            'fuchsia' => ['label' => 'Fuchsia', 'accent' => '#d946ef', 'tint' => '#fdf4ff'],
            'pink' => ['label' => 'Roze', 'accent' => '#f472b6', 'tint' => '#fdf2f8'],
            'slate' => ['label' => 'Leigrijs', 'accent' => '#64748b', 'tint' => '#f1f5f9'],
            'black' => ['label' => 'Zwart', 'accent' => '#000000', 'tint' => '#f1f5f9'],
            'white' => ['label' => 'Wit', 'accent' => '#ffffff', 'tint' => '#f8fafc'],
        ],
        // Donations are closed now that the event is over. Set DONATIONS_CLOSED=false to accept them again.
        'donationsClosed' => (bool) env('DONATIONS_CLOSED', true),
        'donation' => ['minCents' => 100, 'maxCents' => 500000, 'transactionFeeCents' => 25],
        'stream' => ['live' => false, 'url' => 'https://www.youtube.com/@DCterra24uur'],
        'highlights' => [
            ['icon' => 'game', 'title' => '24 UUR LIVE', 'text' => 'Non-stop gaming en entertainment'],
            ['icon' => 'heart', 'title' => 'VOOR WENSSTICHTING DRENTHE', 'text' => 'Samen wensen mogelijk maken!'],
            ['icon' => 'users', 'title' => 'STUDENTEN & DOCENTEN', 'text' => 'De hele school doet mee'],
            ['icon' => 'trophy', 'title' => 'CHALLENGES', 'text' => 'Bij elke mijlpaal iets bijzonders'],
            ['icon' => 'building', 'title' => 'SPONSOREN', 'text' => 'Maak dit evenement mogelijk'],
        ],
        'challenges' => [
            ['amountCents' => 5000, 'name' => 'Rad van Pech', 'description' => 'De eerste deelnemer draait aan het challenge-rad en krijgt een korte, veilige opdracht die direct energie in de stream brengt.'],
            ['amountCents' => 10000, 'name' => 'Controller Chaos', 'description' => 'Tien minuten gamen met een vooraf gekozen handicap, zoals gewijzigde controls of een ongewone controller.'],
            ['amountCents' => 20000, 'name' => 'Zuur Challenge', 'description' => 'Een deelnemer proeft een aantal veilige zure producten en probeert de smaken te herkennen.'],
            ['amountCents' => 30000, 'name' => 'Docent Takes Over', 'description' => 'Een docent neemt vijftien minuten de plek van een student over in een gekozen game.'],
            ['amountCents' => 40000, 'name' => 'Karaoke Roulette', 'description' => 'Het rad bepaalt wie een korte karaoke-opdracht krijgt. Geen lange show, maar een kort en streambaar moment.'],
            ['amountCents' => 50000, 'name' => 'Student vs. Docent', 'description' => 'De eerste grote battle: bijvoorbeeld Mario Kart, Rocket League, FC of een andere geschikte game. De verliezer draait aan het rad.'],
            ['amountCents' => 60000, 'name' => 'Mystery Box', 'description' => 'Deelnemers voelen voorwerpen zonder te kijken en raden binnen de tijd wat het is.'],
            ['amountCents' => 70000, 'name' => 'Retro Gaming', 'description' => 'Een moderne gamer krijgt een oude game en moet binnen een vaste tijd een doel halen.'],
            ['amountCents' => 80000, 'name' => 'Try Not To Laugh', 'description' => 'Twee deelnemers proberen elkaar aan het lachen te maken. Wie lacht, krijgt een kleine opdracht.'],
            ['amountCents' => 90000, 'name' => 'One Life Challenge', 'description' => 'Eén leven of één poging om een vooraf bepaald gamingdoel te halen.'],
            ['amountCents' => 100000, 'name' => 'THE 1K BATTLE', 'description' => 'Groot live moment met twee teams, presentatie, aftellen en een duidelijke finale. Bij voorkeur studenten tegen docenten.'],
            ['amountCents' => 110000, 'name' => 'Kijkers Bepalen', 'description' => 'Via een poll kiezen kijkers uit drie vooraf goedgekeurde challenges.'],
            ['amountCents' => 120000, 'name' => 'Docenten Battle', 'description' => 'Twee docenten nemen het tegen elkaar op in een game die studenten vooraf kiezen.'],
            ['amountCents' => 130000, 'name' => 'Rad van Pech XL', 'description' => 'Een grotere versie van het rad met iets uitdagendere, maar veilige en vrijwillige opdrachten.'],
            ['amountCents' => 140000, 'name' => 'UTP Speedrun', 'description' => 'Wie maakt het snelst een correct werkende netwerkkabel? Het resultaat wordt gecontroleerd met een kabeltester.'],
            ['amountCents' => 150000, 'name' => 'Team Battle', 'description' => 'Een team studenten tegen een team docenten in een multiplayergame of een korte reeks spellen.'],
            ['amountCents' => 160000, 'name' => 'Blind Proeven', 'description' => 'Geblinddoekt veilige smaken of producten herkennen: snel, eenvoudig en goed voor de stream.'],
            ['amountCents' => 170000, 'name' => 'Gaming Handicap', 'description' => 'Een gamer krijgt voor een korte ronde een extra beperking, bijvoorbeeld één hand of beperkte knoppen.'],
            ['amountCents' => 180000, 'name' => 'Studenten Bepalen Docentchallenge', 'description' => 'Studenten kiezen uit een vooraf goedgekeurde lijst welke docentchallenge wordt uitgevoerd.'],
            ['amountCents' => 190000, 'name' => 'Silent Gaming', 'description' => 'Een co-opteam moet samenwerken zonder met elkaar te praten.'],
            ['amountCents' => 200000, 'name' => 'THE 2K CHALLENGE', 'description' => 'Groot showmoment met meerdere deelnemers: een combinatie van gaming, ICT of een teamopdracht met presentator en live aftellen.'],
            ['amountCents' => 250000, 'name' => 'Grote Nachtchallenge', 'description' => 'Speciaal nachtelijk showmoment, bijvoorbeeld horror gaming, een teamchallenge of een combinatie van gaming en opdrachten.'],
            ['amountCents' => 300000, 'name' => 'Docenten Special', 'description' => 'Een grotere challenge waarin meerdere docenten tegelijk deelnemen.'],
            ['amountCents' => 350000, 'name' => 'Great Teacher Challenge', 'description' => 'Docenten worden als team uitgedaagd door studenten.'],
            ['amountCents' => 400000, 'name' => 'ICT Battle', 'description' => 'Een reeks van UTP, hardware, troubleshooting en gaming. Het snelste team wint.'],
            ['amountCents' => 450000, 'name' => 'Community Challenge', 'description' => 'Kijkers krijgen invloed op de inhoud via een poll of keuzemenu.'],
            ['amountCents' => 500000, 'name' => 'HALFWAY MADNESS', 'description' => 'Een vooraf gepromoot groot showmoment met veel deelnemers en extra presentatie.'],
            ['amountCents' => 600000, 'name' => 'DCTerra Battle', 'description' => 'Teams of groepen binnen DCTerra nemen het tegen elkaar op.'],
            ['amountCents' => 700000, 'name' => 'Boss Battle', 'description' => 'De beste gamers of teams nemen het op tegen een sterke tegenstander of gast.'],
            ['amountCents' => 750000, 'name' => 'SECRET CHALLENGE', 'description' => 'De challenge wordt vooraf alleen geteased en pas live onthuld.'],
            ['amountCents' => 800000, 'name' => 'Iedereen Doet Mee', 'description' => 'Een grote zaalbrede activiteit waarbij zoveel mogelijk deelnemers tegelijk betrokken zijn.'],
            ['amountCents' => 900000, 'name' => 'Final Boss', 'description' => 'Een zware maar veilige eindchallenge met een combinatie van gaming en ICT.'],
            ['amountCents' => 1000000, 'name' => 'THE ULTIMATE 10K', 'description' => 'Grote finale: iedereen verzamelen, de teller groot in beeld, de laatste challenge, het eindbedrag en het afsluitmoment.'],
        ],
        'schedule' => [
            ['id' => 'opening', 'date' => '2026-12-16', 'time' => '10:00–10:30', 'title' => 'Officiële opening', 'description' => 'Welkom, uitleg over 24 Uur Live, Wensstichting Drenthe, het doelbedrag en het programma.'],
            ['id' => 'gaming-block-1', 'date' => '2026-12-16', 'time' => '10:30–12:00', 'title' => 'Gaming blok 1', 'description' => 'Eerste games met studenten en kleine openingschallenges.'],
            ['id' => 'lunch-program', 'date' => '2026-12-16', 'time' => '12:00–13:00', 'title' => 'Lunchprogramma', 'description' => 'Interviews, donatietussenstand en sponsorvermeldingen.'],
            ['id' => 'student-challenge', 'date' => '2026-12-16', 'time' => '13:00–14:30', 'title' => 'Student Challenge', 'description' => 'Studenten nemen het tegen elkaar op in een geplande challenge.'],
            ['id' => 'dcterra-in-action', 'date' => '2026-12-16', 'time' => '14:30–16:00', 'title' => 'DCTerra in actie', 'description' => 'Ruimte voor bijdragen en activiteiten van andere opleidingen.'],
            ['id' => 'studio-block', 'date' => '2026-12-16', 'time' => '16:00–17:00', 'title' => 'Studioblok', 'description' => 'Interviews, gasten, Wensstichting Drenthe, sponsors en tussenstand.'],
            ['id' => 'gaming-block-2', 'date' => '2026-12-16', 'time' => '17:00–18:00', 'title' => 'Gaming blok 2', 'description' => 'Gaming en opbouw richting het avondprogramma.'],
            ['id' => 'evening-show-1', 'date' => '2026-12-16', 'time' => '18:00–20:00', 'title' => 'Avondshow - Kevin', 'description' => 'Challenges, gasten en donatieacties.', 'presenter' => 'Kevin'],
            ['id' => 'student-vs-teacher', 'date' => '2026-12-16', 'time' => '20:00–21:30', 'title' => 'Student vs. Docent', 'description' => 'Studenten nemen het op tegen docenten.'],
            ['id' => 'evening-show-2', 'date' => '2026-12-16', 'time' => '21:30–23:00', 'title' => 'Avondshow - Kevin', 'description' => 'Grote challenges, donatiemijlpalen en tussenstand.', 'presenter' => 'Kevin'],
            ['id' => 'night-program-start', 'date' => '2026-12-16', 'time' => '23:00–00:00', 'title' => 'Start nachtprogramma', 'description' => 'Wisseling van presentatoren en kennismaking met het nachtteam.'],
            ['id' => 'night-gaming', 'date' => '2026-12-17', 'time' => '00:00–02:00', 'title' => 'Nachtgaming', 'description' => 'Toernooien, multiplayer en kijkerschallenges.'],
            ['id' => 'mystery-challenge', 'date' => '2026-12-17', 'time' => '02:00–03:00', 'title' => 'Mystery Challenge', 'description' => 'Speciale nachtchallenge.'],
            ['id' => 'night-marathon', 'date' => '2026-12-17', 'time' => '03:00–05:00', 'title' => 'Nachtmarathon', 'description' => 'Langere gamesessie met het nachtteam.'],
            ['id' => 'night-studio', 'date' => '2026-12-17', 'time' => '05:00–06:00', 'title' => 'Nachtstudio', 'description' => 'Rustiger studioprogramma, terugblik en tussenstand.'],
            ['id' => 'last-night-hour', 'date' => '2026-12-17', 'time' => '06:00–07:00', 'title' => 'Laatste nachtuur', 'description' => 'Challenge richting de overdracht aan de ochtendploeg.'],
            ['id' => 'morning-show', 'date' => '2026-12-17', 'time' => '07:00–08:00', 'title' => 'Ochtendshow', 'description' => 'Nieuwe presentatoren en een terugblik op de nacht.'],
            ['id' => 'final-challenges', 'date' => '2026-12-17', 'time' => '08:00–09:00', 'title' => 'Final Challenges', 'description' => 'Laatste challenges en de laatste donatiepush.'],
            ['id' => 'foundation', 'date' => '2026-12-17', 'time' => '09:00–09:30', 'title' => 'Wensstichting Drenthe', 'description' => 'Het goede doel centraal en de voorlopige eindstand.'],
            ['id' => 'grand-finale', 'date' => '2026-12-17', 'time' => '09:30–10:00', 'title' => 'Grote finale', 'description' => 'Eindbedrag, bedankjes aan sponsors en crew, en de officiële afsluiting.'],
        ],
        'sponsorTiers' => [
            ['id' => 'gold', 'name' => 'Goud', 'price' => 'Meer dan € 100', 'sponsors' => []],
            ['id' => 'silver', 'name' => 'Zilver', 'price' => '€ 50 tot € 100', 'sponsors' => []],
            ['id' => 'bronze', 'name' => 'Brons', 'price' => 'Tot € 50', 'sponsors' => []],
        ],
        'sponsorBenefits' => ['Zichtbaarheid tijdens de livestream', 'Vermelding op onze website', 'Samen steun je een goed doel'],
    ],
    'socials' => [
        ['label' => 'YouTube', 'icon' => 'youtube', 'href' => 'https://www.youtube.com/@DCterra24uur'],
        ['label' => 'Instagram', 'icon' => 'instagram', 'href' => 'https://www.instagram.com/dcterra24uurlive/'],
        ['label' => 'Twitch', 'icon' => 'twitch', 'href' => 'https://www.twitch.tv/dcterra24uur'],
    ],
    'pages' => [
        'home' => [
            'route' => 'home', 'label' => 'Home', 'heading' => '24 uur samen. 1 goed doel.',
            'description' => 'DCTerra 24 Uur Live: samen gamen, challenges aangaan en wensen mogelijk maken voor Wensstichting Drenthe.',
        ],
        'livestream' => [
            'route' => 'livestream.index', 'label' => 'Livestream', 'heading' => 'Kijk mee. Doe mee.',
            'description' => 'Volg DCTerra 24 Uur Live via YouTube. Een etmaal vol gaming, challenges en entertainment voor het goede doel.',
        ],
        'donations' => [
            'route' => 'donations.index', 'label' => 'Doneren', 'heading' => 'Help wensen mogelijk maken.',
            'description' => 'Steun Wensstichting Drenthe. Doneer en help bijzondere wensen mogelijk maken.',
            'closed' => [
                'label' => 'Eindstand', 'heading' => 'Bedankt voor jullie steun!',
                'description' => 'DCTerra 24 Uur Live is afgelopen en doneren kan niet meer. Bekijk wat we samen hebben opgehaald voor Wensstichting Drenthe.',
            ],
        ],
        'donation-wall' => [
            'route' => 'donations.public.index', 'label' => 'Donaties', 'heading' => 'Samen maken we wensen waar.',
            'description' => 'Bekijk alle openbare donaties en de persoonlijke berichten van onze donateurs voor Wensstichting Drenthe.',
        ],
        'participants' => [
            'route' => 'participants.index', 'label' => 'Deelnemers', 'heading' => 'Ontmoet onze deelnemers.',
            'description' => 'Ontmoet de studenten achter onze actie. Bekijk de top 5, lees hun verhaal en help jouw favoriete deelnemer het donatiedoel te behalen.',
            'closed' => ['description' => 'Ontmoet de studenten achter onze actie. Bekijk de top 5, lees hun verhaal en zie wat ze samen hebben opgehaald.'],
        ],
        'challenges' => [
            'route' => 'challenges.index', 'label' => 'Challenges', 'heading' => 'Hoe meer we ophalen, hoe meer we doen!',
            'description' => 'Ontdek alle challenge-mijlpalen. Elke bijdrage brengt ons dichter bij de volgende uitdaging tijdens de livestream.',
            'closed' => ['heading' => 'Dit hebben we samen vrijgespeeld!', 'description' => 'De actie is afgelopen. Bekijk welke challenge-mijlpalen we dankzij alle donaties hebben behaald.'],
        ],
        'program' => [
            'route' => 'program.index', 'label' => 'Programma', 'heading' => '24 uur op het programma.',
            'description' => 'Van de officiële aftrap tot de finale: bekijk de voorlopige planning van DCTerra 24 Uur Live.',
        ],
        'sponsors' => [
            'route' => 'sponsors.index', 'label' => 'Sponsoren', 'heading' => 'Samen maken we dit mogelijk.',
            'description' => 'Bedrijven, organisaties en ondernemers steunen DCTerra 24 Uur Live en helpen Wensstichting Drenthe.',
        ],
        'about' => [
            'route' => 'about.index', 'label' => 'Over ons', 'heading' => '24 uur. 1 goed doel. Samen sterker.',
            'description' => 'Studenten, docenten en sponsoren zetten zich samen in voor Wensstichting Drenthe. Lees meer over het evenement en het goede doel.',
        ],
    ],
];
