<?php

namespace Risistar\Tests\Integration;

use MessageKind;
use MissionCaseRecycling;
use MissionCaseStay;
use MissionCaseTransport;
use PlayerUtil;
use ShowMessagesPage;

/**
 * The Flottes tab: fleet messages are type 5 and say when they are sent which fleet event they report
 * (message_kind), from the mission and whether the fleet owner is the receiver. Its filters and mass actions
 * stay inside the tab.
 */
class MessageKindTest extends MissionTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (['class.BuildFunctions', 'class.PlanetRessUpdate', 'class.MissionFunctions', 'AchievementService.class',
            'missions/Mission.interface', 'missions/MissionCaseTransport.class', 'missions/MissionCaseRecycling.class',
            'missions/MissionCaseStay.class'] as $file) {
            require_once self::rootPath().'includes/classes/'.$file.'.php';
        }
        require_once self::rootPath().'includes/pages/game/ShowMessagesPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
    }

    /** [type, kind] of the messages $owner got after message $after, oldest first. */
    private function received(int $owner, int $after): array
    {
        return array_map(static fn (array $row) => [(int) $row['message_type'], (int) $row['message_kind']], self::$db->select(
            'SELECT message_type, message_kind FROM %%MESSAGES%% WHERE message_owner = :owner AND message_id > :after ORDER BY message_id;',
            [':owner' => $owner, ':after' => $after]));
    }

    private function lastMessageId(): int
    {
        return (int) self::$db->selectSingle('SELECT COALESCE(MAX(message_id), 0) AS id FROM %%MESSAGES%%;', [], 'id');
    }

    public function testTransportToAnotherPlayerIsSentForTheOwnerAndReceivedForTheTarget(): void
    {
        $before = $this->lastMessageId();
        $fleet = $this->sendFleet(3, [202 => 1], TIMESTAMP - 10, [901 => 100]);
        (new MissionCaseTransport($fleet))->TargetEvent();

        $this->assertSame([[5, MessageKind::SENT]], $this->received((int) $fleet['fleet_owner'], $before));
        $this->assertSame([[5, MessageKind::RECEIVED]], $this->received((int) $this->target['id_owner'], $before));
    }

    public function testTransportBetweenOwnPlanetsIsInternalAndItsReturnIsABack(): void
    {
        $this->target = $this->createColony($GLOBALS['USER']);
        $before = $this->lastMessageId();
        $fleet = $this->sendFleet(3, [202 => 1], TIMESTAMP - 10, [901 => 100]);
        (new MissionCaseTransport($fleet))->TargetEvent();
        $this->assertSame([[5, MessageKind::INTERNAL]], $this->received((int) $fleet['fleet_owner'], $before));

        $back = self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $fleet['fleet_id']]);
        (new MissionCaseTransport($back))->ReturnEvent();
        $this->assertSame([[5, MessageKind::INTERNAL], [5, MessageKind::BACK]], $this->received((int) $fleet['fleet_owner'], $before));
    }

    public function testRecyclingAndStationingAreTagged(): void
    {
        $owner = (int) $GLOBALS['USER']['id'];
        self::$db->update('UPDATE %%PLANETS%% SET der_metal = 5000, der_crystal = 3000 WHERE id = :id', [':id' => $this->target['id']]);
        $before = $this->lastMessageId();
        (new MissionCaseRecycling($this->sendFleet(8, [209 => 1], TIMESTAMP - 10)))->TargetEvent();
        $this->assertSame([[5, MessageKind::RECYCLING]], $this->received($owner, $before));

        $this->target = $this->createColony($GLOBALS['USER']);
        $before = $this->lastMessageId();
        (new MissionCaseStay($this->sendFleet(4, [202 => 1], TIMESTAMP - 10)))->TargetEvent();
        $this->assertSame([[5, MessageKind::STAY]], $this->received($owner, $before));
    }

    public function testFleetFilterAndDeleteUnmarkedStayInsideTheOpenTab(): void
    {
        $owner = (int) $GLOBALS['USER']['id'];
        $sender = (int) $this->target['id_owner'];
        self::$db->delete('DELETE FROM %%MESSAGES%% WHERE message_owner = :owner;', [':owner' => $owner]);
        PlayerUtil::sendMessage($owner, 0, 'Tour', 5, 'Retour', 'back', TIMESTAMP - 2, null, 1, 1, MessageKind::BACK);
        $keep = $this->lastMessageId();
        PlayerUtil::sendMessage($owner, 0, 'Tour', 5, 'Retour', 'back 2', TIMESTAMP - 1, null, 1, 1, MessageKind::BACK);
        PlayerUtil::sendMessage($owner, 0, 'Tour', 5, 'Recyclage', 'recy', TIMESTAMP, null, 1, 1, MessageKind::RECYCLING);
        PlayerUtil::sendMessage($owner, $sender, 'Joueur', 1, 'Salut', 'hello', TIMESTAMP);

        $_REQUEST = ['messcat' => 5, 'kind' => MessageKind::BACK];
        $this->callPage($this->page(ShowMessagesPage::class, ['initTemplate', 'setWindow']), 'view');
        $this->assertSame(['back 2', 'back'], array_column($this->assigned['MessageList'], 'text'));
        $this->assertSame(2, $this->assigned['fleetKinds'][MessageKind::BACK]);
        $this->assertSame(1, $this->assigned['fleetKinds'][MessageKind::RECYCLING]);

        // "Delete the messages not marked" in Mes retours: the other return goes, the recycling and the player message stay.
        $_REQUEST = $_POST = ['messcat' => 5, 'kind' => MessageKind::BACK, 'side' => 1,
            'messageID' => [$keep => 1], 'submitTop' => 1, 'actionTop' => 'deleteunmarked'];
        $this->callPage($this->page(ShowMessagesPage::class), 'action');
        $left = self::$db->select('SELECT message_text FROM %%MESSAGES%% WHERE message_owner = :owner AND message_deleted IS NULL ORDER BY message_id;',
            [':owner' => $owner]);
        $this->assertSame(['back', 'recy', 'hello'], array_column($left, 'message_text'));
        $this->assertStringContainsString('kind='.MessageKind::BACK, $this->redirected);
    }

    public function testDeletingFromEitherMailboxKeepsTheOtherCopyVisible(): void
    {
        [$alice, $bob] = $this->players(2);
        $config = \Config::get();
        $previous = $config->message_delete_behavior;
        try {
            foreach ([0, 1] as $delayed) {
                $config->message_delete_behavior = $delayed;
                PlayerUtil::sendMessage($bob['id'], $alice['id'], 'A', 1, 'Sujet', 'aller', TIMESTAMP);
                $sent = $this->lastMessageId();
                PlayerUtil::sendMessage($alice['id'], $bob['id'], 'B', 1, 'Sujet', 'retour', TIMESTAMP);
                $reply = $this->lastMessageId();
                $this->setUser($alice);
                $_REQUEST = $_POST = ['messcat'=>999, 'actionTop'=>'deletetypeall', 'submitTop'=>1];
                $this->callPage($this->page(ShowMessagesPage::class), 'action');
                $this->assertEquals(1, self::$db->selectSingle('SELECT message_unread FROM %%MESSAGES%% WHERE message_id=:id AND message_deleted IS NULL;', [':id'=>$sent], 'message_unread'));
                $this->assertNotContains($sent, $this->visibleMessages(999));
                $this->assertContains($reply, $this->visibleMessages(1));
                $_REQUEST = $_POST = ['messcat'=>1, 'actionTop'=>'deletemarked', 'submitTop'=>1, 'messageID'=>[$reply=>1]];
                $this->callPage($this->page(ShowMessagesPage::class), 'action');
                $this->assertNotContains($reply, $this->visibleMessages(1));
                $this->setUser($bob);
                $this->assertContains($sent, $this->visibleMessages(1));
                $this->assertContains($reply, $this->visibleMessages(999));
                $_REQUEST = $_POST = ['messcat'=>999, 'actionBottom'=>'deletemarked', 'submitBottom'=>1, 'messageID'=>[$reply=>1]];
                $this->callPage($this->page(ShowMessagesPage::class), 'action');
                $this->assertNotContains($reply, $this->visibleMessages(999));
                $this->assertEquals($delayed, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%% WHERE message_id=:id;', [':id'=>$reply], 'n'));
            }
        } finally {
            $config->message_delete_behavior = $previous;
        }
    }

    private function visibleMessages(int $category): array
    {
        $_POST = [];
        $_REQUEST = ['messcat'=>$category];
        $this->callPage($this->page(ShowMessagesPage::class, ['initTemplate', 'setWindow']), 'view');
        return array_map('intval', array_column($this->assigned['MessageList'], 'id'));
    }
}
