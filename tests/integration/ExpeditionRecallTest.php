<?php

namespace Risistar\Tests\Integration;

use FleetFunctions;

class ExpeditionRecallTest extends MissionTestCase
{
    public function testALandingExpeditionListsItsShipsAndCargoInTheFleetMessages(): void
    {
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseExpedition.class.php';
        $fleet = $this->sendFleet(15, [203 => 2, 240 => 5], TIMESTAMP + 600, [901 => 1500]);
        $fleet['fleet_end_time'] = TIMESTAMP;
        $before = (int) self::$db->selectSingle('SELECT COALESCE(MAX(message_id), 0) AS id FROM %%MESSAGES%%;', [], 'id');

        (new \MissionCaseExpedition($fleet))->ReturnEvent();

        $message = self::$db->selectSingle('SELECT * FROM %%MESSAGES%% WHERE message_id > :id AND message_owner = :owner;',
            [':id' => $before, ':owner' => $GLOBALS['USER']['id']]);
        $this->assertEquals([\MessageKind::FLEET_TYPE, \MessageKind::BACK], [$message['message_type'], $message['message_kind']]);
        foreach ([$GLOBALS['LNG']['tech'][203] . ' ×2', $GLOBALS['LNG']['tech'][240] . ' ×5', pretty_number(1500)] as $part) {
            $this->assertStringContainsString($part, $message['message_text']);
        }
    }

    public function testAnotherRecallHasAlreadySentTheExpeditionHome(): void
    {
        $fleet = $this->sendFleet(15, [203 => 1], TIMESTAMP + 600);
        $id = [':id' => $fleet['fleet_id']];
        self::$db->update('UPDATE %%FLEETS%% SET fleet_mess = :hold WHERE fleet_id = :id;', $id + [':hold' => FLEET_HOLD]);
        self::$db->update('UPDATE %%PLANETS%% SET ' . $GLOBALS['resource'][203] . ' = :ships WHERE id = :id;',
            [':ships' => $GLOBALS['PLANET'][$GLOBALS['resource'][203]], ':id' => $GLOBALS['PLANET']['id']]);
        self::$db->commit();
        try {
            $this->withStaleSnapshot(
                'UPDATE ' . FLEETS . ' SET fleet_mess = :back WHERE fleet_id = :id;',
                $id + [':back' => FLEET_RETURN],
                fn () => $this->assertFalse(FleetFunctions::SendFleetBack($GLOBALS['USER'], $fleet['fleet_id']))
            );
        } finally {
            self::$db->delete('DELETE FROM %%FLEETS_EVENT%% WHERE fleetID = :id;', $id);
            self::$db->delete('DELETE FROM %%LOG_FLEETS%% WHERE fleet_id = :id;', $id);
            self::$db->delete('DELETE FROM %%FLEETS%% WHERE fleet_id = :id;', $id);
        }
    }

    public function testRecallDuringHoldFliesTheOutwardDistanceAndStopsAllTicks(): void
    {
        $this->assertRecall(FLEET_HOLD, TIMESTAMP - 4000, TIMESTAMP - 3600, 400);
    }

    public function testRecallOnTheWayOutOnlyRetracesTheTimeAlreadyFlown(): void
    {
        $this->assertRecall(FLEET_OUTWARD, TIMESTAMP - 120, TIMESTAMP + 280, 120);
    }

    private function assertRecall(int $state, int $start, int $arrival, int $duration): void
    {
        $cargo = [901 => 17, 902 => 13, 903 => 11];
        $fleet = $this->sendFleet(15, [203 => 1], $arrival, $cargo);
        $id = [':id' => $fleet['fleet_id']];
        self::$db->update('UPDATE %%FLEETS%% SET start_time = :start, fleet_mess = :state,
            fleet_end_stay = :stay, fleet_expedition_state = :progress WHERE fleet_id = :id',
            $id + [':start' => $start, ':state' => $state, ':stay' => $arrival + 7200,
                ':progress' => json_encode(['hour' => 1, 'hadFight' => true])]);
        if ($state === FLEET_HOLD) {
            // A step of the hold already due and not played yet: the recall would dodge it.
            $this->assertFalse(FleetFunctions::SendFleetBack($GLOBALS['USER'], $fleet['fleet_id']));
            $this->assertEquals(FLEET_HOLD, self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id', $id, 'fleet_mess'));
            // Once the hold is up to date, its next hour is still to come.
            self::$db->update('UPDATE %%FLEETS_EVENT%% SET time = :time WHERE fleetID = :id', $id + [':time' => TIMESTAMP + 600]);
        }

        $this->assertTrue(FleetFunctions::SendFleetBack($GLOBALS['USER'], $fleet['fleet_id']));
        $back = self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_id = :id', $id);
        $this->assertNull($back['fleet_expedition_state']);
        foreach ([901 => 'metal', 902 => 'crystal', 903 => 'deuterium'] as $key => $resource) {
            $this->assertEquals($cargo[$key], $back['fleet_resource_' . $resource]);
        }
        $log = self::$db->selectSingle('SELECT * FROM %%LOG_FLEETS%% WHERE fleet_id = :id', $id);
        foreach ([$back, $log] as $row) {
            $this->assertEquals(FLEET_RETURN, $row['fleet_mess']);
            $this->assertEquals(TIMESTAMP, $row['fleet_end_stay']);
            $this->assertEquals(TIMESTAMP + $duration, $row['fleet_end_time']);
        }
        $this->assertEquals(TIMESTAMP + $duration, self::$db->selectSingle(
            'SELECT time FROM %%FLEETS_EVENT%% WHERE fleetID = :id', $id, 'time'
        ));
        $this->assertFalse(FleetFunctions::SendFleetBack($GLOBALS['USER'], $fleet['fleet_id']));
    }
}
