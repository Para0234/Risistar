<?php

namespace Risistar\Tests\Unit;

require_once __DIR__ . '/../../includes/pages/game/AbstractGamePage.class.php';
require_once __DIR__ . '/../../includes/pages/game/ShowTechtreePage.class.php';

class TechtreeFilterTest extends UnitTestCase
{
    public function testHidesInactiveClassesAndTheirTechsWhileKeepingEasterEggShips(): void
    {
        $resource = [
            137 => 'potato_crown',
            138 => 'centralisation',
            139 => 'escalation',
            141 => 'carried_operations',
            143 => 'larrysluckycoin',
            144 => 'profitincrease',
            202 => 'small_ship_cargo',
            226 => 'kamikaze_sonde',
            232 => 'Daedalus',
            238 => 'QuatSansDisse',
            239 => 'gilbert',
            256 => 'logistics_drone',
            266 => 'experiment_carrier',
            275 => 'viauldout_shipment',
            280 => 'corsair_corvette',
            651 => 'admin',
            652 => 'class_explorer',
            653 => 'class_raider',
            654 => 'class_miner',
            655 => 'class_lone',
            656 => 'class_merchant',
            657 => 'npc_class_pirate',
            658 => 'class_ability_bruiser',
            667 => 'class_corsair',
        ];
        $requirements = [
            141 => [651 => 1],
            226 => [651 => 1],
            238 => [651 => 1],
            652 => [651 => 1],
            653 => [651 => 1],
            654 => [651 => 1],
            655 => [651 => 1],
            656 => [651 => 1],
            657 => [651 => 1],
            667 => [651 => 1],
            143 => [652 => 1],
            139 => [653 => 1],
            137 => [654 => 1],
            138 => [655 => 1],
            239 => [655 => 1],
            144 => [656 => 1],
            232 => [656 => 1],
            266 => [141 => 2],
            275 => [656 => 1],
            280 => [667 => 1],
        ];
        $all = array_merge([100], [137, 138, 139, 141, 143, 144], [200], [202, 226, 232, 238, 239, 256, 266, 275, 280], [600], [651, 652, 653, 654, 655, 656, 657, 658, 667]);

        $filtered = \ShowTechtreePage::filterElements($all, $requirements, [], $resource, [275], [226, 256]);

        foreach ([137, 138, 139, 141, 143, 144, 232, 239, 256, 266, 275, 651, 652, 653, 654, 655, 656, 657] as $gone) {
            $this->assertNotContains($gone, $filtered, "element $gone must be hidden");
        }
        foreach ([100, 200, 600, 202, 226, 238, 280, 658, 667] as $kept) {
            $this->assertContains($kept, $filtered, "element $kept must stay visible");
        }

        // If a player holds an old class, its tree becomes visible for them.
        $withLone = \ShowTechtreePage::filterElements($all, $requirements, ['class_lone' => 1], $resource, [275], [226, 256]);
        $this->assertContains(655, $withLone);
        $this->assertContains(138, $withLone);
        $this->assertContains(239, $withLone);
        $this->assertNotContains(656, $withLone);
        $this->assertNotContains(232, $withLone);
    }

    public function testBattleSimulatorHidesLegacyAndAdminGatedShips(): void
    {
        require_once __DIR__ . '/../../includes/pages/game/ShowBattleSimulatorPage.class.php';

        $resource = [
            141 => 'airborne_combat',
            202 => 'small_ship_cargo',
            212 => 'solar_satelit',
            226 => 'kamikaze_sonde',
            232 => 'Daedalus',
            238 => 'QuatSansDisse',
            239 => 'gilbert',
            245 => 'striker',
            256 => 'logistics_drone',
            266 => 'experiment_carrier',
            274 => 'fs_r91',
            275 => 'viauldout_shipment',
            280 => 'corsair_corvette',
            401 => 'misil_launcher',
            651 => 'admin',
            655 => 'class_lone',
            656 => 'class_merchant',
            657 => 'class_carrier',
            667 => 'class_corsaire',
        ];
        $requirements = [
            141 => [657 => 1],
            226 => [651 => 1],
            232 => [656 => 1],
            238 => [651 => 1],
            239 => [655 => 1],
            266 => [141 => 2],
            274 => [141 => 10],
            275 => [656 => 1],
            280 => [667 => 1],
            655 => [651 => 1],
            656 => [651 => 1],
            657 => [651 => 1],
        ];
        $fleetIds = [202, 212, 226, 232, 238, 239, 245, 256, 266, 274, 275, 280];
        $defenseIds = [401];

        $lists = \ShowBattleSimulatorPage::buildVisibleUnitLists(
            $fleetIds,
            $defenseIds,
            $requirements,
            [],
            $resource,
            [275],
            [226, 256],
            []
        );

        foreach ([232, 239, 256, 266, 274, 275] as $hidden) {
            $this->assertNotContains($hidden, $lists['fleet'], "ship $hidden must be hidden in simulator");
            $this->assertNotContains($hidden, $lists['defense'], "ship $hidden must not appear in defense list");
        }
        foreach ([202, 226, 238, 245, 280] as $kept) {
            $this->assertContains($kept, $lists['fleet'], "ship $kept must remain in simulator");
        }
        $this->assertContains(212, $lists['defense'], "solar satellite stays in orbital/defense column");
        $this->assertContains(401, $lists['defense']);

        // Explicitly imported spy-report units stay visible even if normally hidden.
        $imported = \ShowBattleSimulatorPage::buildVisibleUnitLists(
            $fleetIds,
            $defenseIds,
            $requirements,
            [],
            $resource,
            [275],
            [226, 256],
            [0 => [1 => [232 => 5]]]
        );
        $this->assertContains(232, $imported['fleet']);
    }

    /** Disabled ships behind the 651 gate, as on a fresh S20 database. */
    private const GATED_RESOURCE = [
        141 => 'carried_operations',
        202 => 'small_ship_cargo',
        226 => 'kamikaze_sonde',
        238 => 'QuatSansDisse',
        239 => 'gilbert',
        280 => 'corsair_corvette',
        651 => 'admin',
        655 => 'class_lone',
        667 => 'class_corsair',
    ];
    private const GATED_REQUIREMENTS = [
        141 => [651 => 1],
        226 => [651 => 1],
        238 => [651 => 1],
        239 => [655 => 1],
        280 => [667 => 1],
        655 => [651 => 1],
        667 => [651 => 1],
    ];

    public function testResolveAlwaysVisibleReadsTechtreeVisibleFlags(): void
    {
        $pricelist = [
            202 => ['cost' => [], 'techtreeVisible' => false],
            226 => ['cost' => [], 'techtreeVisible' => false],
            238 => ['cost' => [], 'techtreeVisible' => true],
            239 => ['cost' => [], 'techtreeVisible' => true],
            651 => ['cost' => [], 'techtreeVisible' => true],
            '280' => ['cost' => [], 'techtreeVisible' => 1],
        ];

        $this->assertSame([238, 239, 280], \ShowTechtreePage::resolveAlwaysVisibleElements($pricelist), '651 never counts.');

        // Flags present but none set: nothing is forced visible (no fallback).
        $this->assertSame([], \ShowTechtreePage::resolveAlwaysVisibleElements([226 => ['techtreeVisible' => false]]));
    }

    public function testCustomAlwaysVisibleListOverridesTheDefault(): void
    {
        $all = [200, 141, 202, 226, 238, 239, 280, 600, 651, 655, 667];
        $resource = self::GATED_RESOURCE;
        $requirements = self::GATED_REQUIREMENTS;

        // Default (null) keeps the historical list: 226, 238, 280, 667 shown, 239 hidden.
        $default = \ShowTechtreePage::filterElements($all, $requirements, [], $resource, [], [226]);
        $this->assertSame($default, \ShowTechtreePage::filterElements($all, $requirements, [], $resource, [], [226], null));
        foreach ([226, 238, 280, 667] as $kept) {
            $this->assertContains($kept, $default);
        }
        $this->assertNotContains(239, $default);

        // DB flags: Gilbert (239) flagged, 226/238 unflagged, 667 flagged (so 280 under it shows up too).
        $flagged = \ShowTechtreePage::filterElements($all, $requirements, [], $resource, [], [226], [239, 667]);
        $this->assertContains(239, $flagged, 'A disabled ship flagged "Visible Techtree" is shown.');
        $this->assertContains(667, $flagged);
        $this->assertContains(280, $flagged, 'Its class is flagged, so the ship is no longer blocked by it.');
        $this->assertNotContains(226, $flagged, 'Unflagged DéDéBé is hidden like any disabled ship.');
        $this->assertNotContains(238, $flagged);
        $this->assertNotContains(655, $flagged);
        $this->assertContains(202, $flagged);
        $this->assertContains(200, $flagged);

        // Nothing flagged: every disabled element is hidden.
        $none = \ShowTechtreePage::filterElements($all, $requirements, [], $resource, [], [226], []);
        $this->assertSame([200, 202, 600], array_values($none));

        // 651 in the list must never unlock the gate.
        $forged = \ShowTechtreePage::filterElements($all, $requirements, [], $resource, [], [226], [651]);
        $this->assertSame([200, 202, 600], array_values($forged));
    }

    public function testBattleSimulatorFollowsTechtreeVisibleFlags(): void
    {
        require_once __DIR__ . '/../../includes/pages/game/ShowBattleSimulatorPage.class.php';

        $fleetIds = [202, 226, 238, 239, 280];
        $build = function (?array $pricelist) use ($fleetIds): array {
            return \ShowBattleSimulatorPage::buildVisibleUnitLists(
                $fleetIds, [], self::GATED_REQUIREMENTS, [], self::GATED_RESOURCE, [], [226], [], $pricelist
            )['fleet'];
        };

        $this->assertSame([202, 226, 238, 280], $build(null), 'No pricelist: historical list.');
        $this->assertSame([202, 239], $build([
            202 => ['techtreeVisible' => false],
            226 => ['techtreeVisible' => false],
            238 => ['techtreeVisible' => false],
            239 => ['techtreeVisible' => true],
            280 => ['techtreeVisible' => false],
            667 => ['techtreeVisible' => false],
        ]));
    }

    public function testInformationRapidFireTargetsHideDisabledShips(): void
    {
        require_once ROOT_PATH . 'includes/pages/game/ShowInformationPage.class.php';

        $targets = [202, 204, 205, 226, 239, 256, 275];
        $requirements = [
            205 => [651 => 1],
            226 => [651 => 1],
            239 => [651 => 1],
            256 => [141 => 1],
            141 => [651 => 1],
        ];
        $pricelist = [
            202 => ['techtreeVisible' => false],
            205 => ['techtreeVisible' => false],
            226 => ['techtreeVisible' => true],
            239 => ['techtreeVisible' => false],
        ];
        $resource = [
            202 => 'small_ship_cargo',
            204 => 'light_hunter',
            205 => 'heavy_hunter',
            226 => 'ddb',
            239 => 'gilbert',
            256 => 'drone_1',
            275 => 'container_1',
        ];
        $filtered = \ShowInformationPage::filterRapidFireTargets($targets, $requirements, [], $resource, [275], [226, 256], $pricelist);

        $this->assertSame([202, 204, 226], array_values($filtered));
    }

    public function testElementHiddenWhenEveryAlternativeIsAdminGated(): void
    {
        $resource = [615 => 'rpg_empereur', 616 => 'rpg_horus', 617 => 'rpg_infini_prod'];
        $alternatives = [617 => [1 => [615 => 1, 616 => 1]]];

        $open = \ShowTechtreePage::filterElements([617], [615 => [651 => 1]], [], $resource, [], [], [], $alternatives);
        $this->assertSame([617], $open);

        $closed = \ShowTechtreePage::filterElements([617], [615 => [651 => 1], 616 => [651 => 1]], [], $resource, [], [], [], $alternatives);
        $this->assertSame([], $closed);
    }

    public function testResolveHiddenShipClassesReadsFromCachedPricelistWithoutSql(): void
    {
        $pricelist = [
            202 => ['shipclass' => 1],
            226 => ['shipclass' => 1000],
            256 => ['shipclass' => '1000'],
            275 => ['shipclass' => 1001],
            276 => ['shipclass' => '1001'],
        ];

        $resolved = \ShowTechtreePage::resolveHiddenShipClasses($pricelist);
        $this->assertSame(['containers' => [275, 276], 'carried' => [226, 256]], $resolved);

        // loadHiddenShipClasses() uses the cached pricelist directly without touching Database::get().
        $this->assertSame($resolved, \ShowTechtreePage::loadHiddenShipClasses($pricelist));
    }
}
