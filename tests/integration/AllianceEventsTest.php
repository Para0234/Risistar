<?php

namespace Risistar\Tests\Integration;

use FlyingFleetsTable;

class AllianceEventsTest extends GamePageTestCase
{
    public function testMemberEventsShowTheirOwnFleetsAndTheAttacksOnThem(): void
    {
        require_once self::rootPath() . 'includes/classes/class.FlyingFleetsTable.php';
        [$member, $outsider, $target] = $this->players(3);
        $member[$GLOBALS['resource'][106]] = 10;
        $this->setUser($member);

        $own = $this->addFleet($member, $target, 101, 1);
        $attack = $this->addFleet($outsider, $member, 102, 1);
        $ownAcs = $this->addFleet($member, $target, 103, 2, 71);
        $this->addFleet($outsider, $target, 104, 2, 71);
        $this->addFleet($outsider, $member, 105, 6);
        $this->addFleet($outsider, $member, 106, 3);

        $table = new FlyingFleetsTable();
        $table->setUser($member['id']);
        $table->setMissions('1,2,3,6');

        // The member's own fleets and the attack on the member; another player's part of the joint attack,
        // probes and transports aimed at the member stay out.
        $this->assertEqualsCanonicalizing([$own, $attack, $ownAcs], self::listed($table->renderTable()));
    }

    public function testAttacksOnAMemberFollowTheMissionsTheAllianceShows(): void
    {
        require_once self::rootPath() . 'includes/classes/class.FlyingFleetsTable.php';
        [$member, $outsider] = $this->players(2);
        $this->setUser($member);
        $this->addFleet($outsider, $member, 107, 1);

        $table = new FlyingFleetsTable();
        $table->setUser($member['id']);
        $table->setMissions('3,4');

        $this->assertSame([], $table->renderTable());
    }

    public function testTheUniverseSettingChoosesWhichEnemyFleetsTheAlliancePageShows(): void
    {
        require_once self::rootPath() . 'includes/classes/class.FlyingFleetsTable.php';
        [$member, $outsider] = $this->players(2);
        $this->setUser($member);
        $attack = $this->addFleet($outsider, $member, 111, 1);
        $recycling = $this->addFleet($outsider, $member, 112, 8);
        $shown = function (int $level) use ($member): array {
            $config = \Config::get();
            $before = $config->alliance_hostile_fleets;
            $config->alliance_hostile_fleets = $level;
            try {
                $table = new FlyingFleetsTable();
                $table->setUser($member['id']);
                $table->setMissions('1,8');
                $listed = self::listed($table->renderTable());
            } finally {
                $config->alliance_hostile_fleets = $before;
            }
            sort($listed);
            return $listed;
        };

        $this->assertSame([], $shown(0));
        $this->assertSame([$attack], $shown(1));
        $this->assertSame([$attack, $recycling], $shown(2));
    }

    public function testTheNextEventComesFirstWhateverTheLengthOfTheFleetIds(): void
    {
        require_once self::rootPath() . 'includes/classes/class.FlyingFleetsTable.php';
        [$member, $target] = $this->players(2);
        $this->setUser($member);
        foreach ([[999999, 7200, 9000], [1000000, 3600, 5400]] as [$id, $arrival, $return]) {
            self::$db->update('UPDATE %%FLEETS%% SET fleet_id = :id, fleet_start_time = :arrival, fleet_end_time = :back WHERE fleet_id = :fleet;',
                [':id' => $id, ':arrival' => TIMESTAMP + $arrival, ':back' => TIMESTAMP + $return, ':fleet' => $this->addFleet($member, $target, 121, 1)]);
        }

        $table = new FlyingFleetsTable();
        $table->setUser($member['id']);

        $this->assertSame([3600, 5400, 7200, 9000], array_column($table->renderTable(), 'resttime'));

        // Same second: the lowest fleet ID first.
        $event = ['returntime' => TIMESTAMP];
        $this->assertSame([(int) (TIMESTAMP . '999'), (int) (TIMESTAMP . '1000')],
            array_keys(FlyingFleetsTable::sortByTime([TIMESTAMP . '1000' => $event, TIMESTAMP . '999' => $event])));
    }

    /** @return int[] the fleets listed: each event is keyed by its time followed by the fleet ID */
    private static function listed(array $events): array
    {
        $prefix = (string) (TIMESTAMP + 3600);
        $ids = [];
        foreach (array_keys($events) as $key) {
            self::assertStringStartsWith($prefix, (string) $key);
            $ids[] = (int) substr((string) $key, strlen($prefix));
        }
        return $ids;
    }

    private function addFleet(array $owner, array $target, int $ships, int $mission, int $group = 0): int
    {
        self::$db->insert('INSERT INTO %%FLEETS%% SET fleet_owner = :owner, fleet_target_owner = :target,
            fleet_start_id = :start, fleet_end_id = :end, fleet_universe = 1, fleet_array = :ships,
            fleet_amount = :amount, fleet_start_time = :arrival, fleet_group = :groupId, fleet_mission = :mission;',
            [':owner' => $owner['id'], ':target' => $target['id'], ':start' => $owner['id_planet'],
                ':end' => $target['id_planet'], ':ships' => '202,' . $ships, ':amount' => $ships,
                ':arrival' => TIMESTAMP + 3600, ':groupId' => $group, ':mission' => $mission]);
        return (int) self::$db->lastInsertId();
    }
}
