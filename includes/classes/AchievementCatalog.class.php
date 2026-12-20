<?php

/** Keys match the permanent users flags. Rewards live in vars (class 800). */
final class AchievementCatalog
{
    public const RECYCLE = ['metal' => 25000000, 'crystal' => 10000000];
    public const BUILD_HOURS = 12;
    public const RESEARCH_HOURS = 24;
    public const PARALLEL_BUILD_PLANETS = 10;

    /** Numeric keys within each category are the historical flag suffixes, in display order. */
    public static function categories(): array
    {
        $productionSimultaneous = [
            'metal_perhour' => 5000000,
            'crystal_perhour' => 3000000,
            'deuterium_perhour' => 1500000,
        ];
        $time = ['long_build' => 1, 'long_research' => 1, 'parallel_builds' => 1];

        return [
            'mines' => self::series('Mines', ['metal_mine', 'crystal_mine', 'deuterium_sintetizer'], [
                [9, 8, 6], [22, 20, 20], [32, 30, 31], [38, 36, 37],
            ], [
                'Introduction',
                'Gestionnaire de ressources',
                'Collectionneur de ressources',
                'Roi de la ressource',
            ]),
            'planet' => self::goals('Production', [
                1 => ['title' => 'Production métallique', 'needs' => ['metal_perhour' => 2000000]],
                2 => ['title' => 'Cristallisation', 'needs' => ['crystal_perhour' => 2500000]],
                3 => ['title' => 'Carburant', 'needs' => ['deuterium_perhour' => 1200000]],
                4 => [
                    'title' => 'La richesse écopaulienne',
                    'needs' => $productionSimultaneous,
                    'revealAfterAll' => [1, 2, 3],
                ],
            ]),
            // 109, 110, 111 in S19 order (Armes, Blindage, Bouclier in TECH.php).
            'tech' => self::series('Militaire', ['military_tech', 'defence_tech', 'shield_tech'], [
                [8, 9, 7], [13, 11, 12], [16, 14, 14], [18, 17, 16],
            ], [
                'Embarquement',
                'Recherche offensive',
                'Iron Hand',
                'Atomisation rectale',
            ]),
            'war' => self::series('Combat', ['wons'], [[50], [250], [750], [1500]], [
                'Nouvel officier',
                'Vétéran du front',
                'Commandant renommé',
                'Forgé par le sang',
            ]),
            'engine' => self::series('Moteurs', ['combustion_tech', 'impulse_motor_tech', 'hyperspace_motor_tech'], [
                [9, 10, 6], [12, 11, 9], [15, 14, 11], [18, 16, 14],
            ], [
                'Voyage spatial',
                'Réglage précis',
                'Voyageur hyperspatial',
                'Rêves de vitesse',
            ]),
            'destroy' => self::series('Destruction', ['kbmetal', 'kbcrystal'], [
                [25000000, 12500000], [250000000, 125000000], [800000000, 400000000], [3000000000, 1500000000],
            ], [
                'Cours intensif',
                'Exterminateur',
                'Bourreau au travail',
                'Prophète de la mort',
            ]),
            'colonization' => self::series('Colonisation', ['planets'], [[2], [5], [8], [10]], [
                'Empire naissant',
                'Globetrotter',
                'Fédération stellaire',
                'Réseau intergalactique',
            ]),
            'moon' => self::series('Lunes', ['moons'], [[1], [4], [7], [10]], [
                'Une bataille, un satellite',
                'Recyclage',
                'Éclipse totale',
                'L’Élite de l’Élite de l’Élite, chef !',
            ]),
            'time' => self::goals('Temps', [
                2 => ['title' => 'Construction à plein temps', 'needs' => ['long_build' => 1]],
                3 => ['title' => 'L’heure de la recherche', 'needs' => ['long_research' => 1]],
                4 => ['title' => 'Partout à la fois', 'needs' => ['active_build_planets' => self::PARALLEL_BUILD_PLANETS]],
                1 => ['title' => 'Course contre la montre', 'needs' => $time, 'revealAfterAny' => [2, 3, 4]],
            ]),
            'storage' => self::series('Stockage', ['metal_store', 'crystal_store', 'deuterium_store'], [
                [9, 8, 7], [12, 11, 10], [14, 13, 12], [17, 16, 15],
            ], [
                'Stockage',
                'Dépôts',
                'Entrepôts de qualité',
                'Abondance',
            ]),
            'community' => self::goals('Communauté', [
                1 => ['title' => 'Cadeau de bienvenue', 'needs' => []],
                2 => ['title' => 'La Confrérie', 'needs' => ['ally_id' => 1]],
                3 => ['title' => 'Frères d’armes !', 'needs' => ['ach_stay_ally_done' => 1],
                    'hint' => 'Il arrive que la meilleure place pour votre flotte soit aux côtés d’un allié…'],
                4 => ['title' => 'Nuit sans lune', 'needs' => ['ach_moon_destroyed' => 1],
                    'hint' => 'Certains astres ne survivent pas au passage d’une flotte implacable…'],
            ]),
            'fleet' => self::goals('Flotte', [
                1 => ['title' => 'À l’assaut !!', 'needs' => ['ach_attacks' => 10]],
                2 => ['title' => 'Scout', 'needs' => ['ach_expedition_done' => 5]],
                3 => ['title' => 'En mémoire de Vyyxed', 'needs' => ['ach_acs_done' => 1]],
                4 => ['title' => 'Le meilleur d’un raid', 'needs' => ['ach_recycling_done' => 1]],
            ]),
            'darkmatter' => self::series('Matière Noire', ['post_mail'], [[3], [6], [10], [15]], [
                'Nouvelle matière',
                'Carbonisation de gemmes',
                'Carbonatation du carburant',
                'Big Bang',
            ]),
            'lab' => self::goals('Laboratoire', [
                1 => ['title' => 'Production de masse', 'needs' => [
                    'metal_proc_tech' => 14, 'crystal_proc_tech' => 14, 'deuterium_proc_tech' => 14,
                ]],
                2 => ['title' => 'Agent très secret', 'needs' => ['spy_tech' => 14]],
                3 => ['title' => 'Énergisant !', 'needs' => ['graviton_tech' => 3]],
                4 => ['title' => 'Impérial', 'needs' => ['rpg_empereur' => 1, 'rpg_horus' => 1], 'any' => true],
            ]),
        ];
    }

    private static function series(string $title, array $fields, array $levels, array $names = []): array
    {
        $tiers = [];
        foreach ($levels as $index => $values) {
            $number = $index + 1;
            $tierTitle = $names[$index] ?? "$title · $number";
            $tiers[$number] = ['title' => $tierTitle, 'needs' => array_combine($fields, $values)];
        }
        return ['title' => $title, 'progressive' => true, 'tiers' => $tiers];
    }

    private static function goals(string $title, array $tiers): array
    {
        return ['title' => $title, 'progressive' => false, 'tiers' => $tiers];
    }

    public static function meets(array $facts, array $needs, bool $any = false): bool
    {
        foreach ($needs as $field => $minimum) {
            if ((($facts[$field] ?? 0) >= $minimum) === $any) {
                return $any;
            }
        }
        return !$any;
    }
}
