<?php

namespace Risistar\Tests\Integration;

use AttackPause;
use Config;
use FleetFunctions;
use Lairs;
use PDO;
use PDOException;
use PlayerUtil;
use ReflectionProperty;
use RuntimeException;
use ShowFleetStep2Page;
use ShowFleetStep3Page;
use ShowFleetTablePage;
use stdClass;
use template;

class LairQuotaTest extends FleetDispatchTestCase
{
    private ?string $modules = null;
    private array $template = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowFleetTablePage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowFleetStep2Page.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules = Config::get(1)->moduls;
        $modules = array_pad(explode(';', $this->modules), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = 1;
        Config::get(1)->moduls = implode(';', $modules);
        // Every lair belongs to the one lair account.
        $this->template = Lairs::settings(1);
        self::$db->update('UPDATE %%PLANETS%% SET spy_sonde = 10 WHERE id = :id;', [':id' => $GLOBALS['PLANET']['id']]);
        $GLOBALS['PLANET']['spy_sonde'] = 10;
        $GLOBALS['USER']['total_points'] = 0;
    }

    protected function tearDown(): void
    {
        Config::get(1)->moduls = $this->modules;
        parent::tearDown();
    }

    private function lair(): array
    {
        $template = $this->template;
        $home = $GLOBALS['PLANET'];
        for ($system = 1; $system <= Config::get(1)->max_system; $system++) {
            for ($position = 1; $position <= Lairs::POSITIONS; $position++) {
                if (PlayerUtil::isPositionFree(1, $home['galaxy'], $system, $position)) {
                    $id = PlayerUtil::createPlanet($home['galaxy'], $system, $position, 1, $template['owner_id'], 'Lair');
                    self::$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier WHERE id = :id;',
                        [':tier' => $template['tier'], ':id' => $id]);
                    return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
                }
            }
        }
        $this->fail('No free position for a lair.');
    }

    private function fleets(): int
    {
        return (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%FLEETS%% WHERE fleet_owner = :owner;',
            [':owner' => $GLOBALS['USER']['id']], 'n');
    }

    /**
     * Sends through fleet step 3 and returns whether a fleet left; a refusal leaves its text in $this->message.
     */
    private function send(array $planet, int $mission = 1, int $group = 0, array $ships = [202 => 1]): bool
    {
        $this->message = null;
        $before = $this->fleets();
        $GLOBALS['_REQUEST'] = ['token' => 'quota-token', 'mission' => $mission];
        $GLOBALS['_SESSION']['fleet']['quota-token'] = [
            'time' => TIMESTAMP, 'fleet' => $ships, 'fleetRoom' => 5000, 'distance' => 5,
            'targetGalaxy' => $planet['galaxy'], 'targetSystem' => $planet['system'],
            'targetPlanet' => $planet['planet'], 'targetType' => 1, 'fleetGroup' => $group, 'fleetSpeed' => 10,
        ];
        $page = $this->getMockBuilder(ShowFleetStep3Page::class)->disableOriginalConstructor()
            ->onlyMethods(['assign', 'display', 'redirectTo', 'printMessage', 'save'])->getMock();
        $page->method('display')->willThrowException(new RuntimeException('page-stopped'));
        $page->method('redirectTo')->willThrowException(new RuntimeException('page-stopped'));
        $page->method('printMessage')->willReturnCallback(function ($message) {
            $this->message = $message;
            throw new RuntimeException('page-stopped');
        });
        (new ReflectionProperty(ShowFleetStep3Page::class, 'ecoObj'))->setValue($page, new stdClass());
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()->onlyMethods(['gotoside'])->getMock();
        (new ReflectionProperty(ShowFleetStep3Page::class, 'tplObj'))->setValue($page, $tpl);
        $this->callPage($page, 'show');
        return $this->fleets() > $before;
    }

    private function assertRefused(string $key, array $planet, int $mission = 1, int $group = 0): void
    {
        $this->assertFalse($this->send($planet, $mission, $group));
        $this->assertSame(FleetFunctions::LairQuotaMessage($key, $planet), $this->message);
    }

    /**
     * Writes a fleet of $owner to $planet that arrives at $arrival, without the step 3 checks.
     */
    private function log(array $planet, int $arrival, int $mission = 1, ?array $owner = null): array
    {
        $owner = $owner ?? $GLOBALS['USER'];
        $home = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $owner['id_planet']]);
        FleetFunctions::sendFleet([202 => 1], $mission, $owner['id'], $home['id'], $home['galaxy'], $home['system'],
            $home['planet'], 1, $planet['id_owner'], $planet['id'], $planet['galaxy'], $planet['system'], $planet['planet'], 1,
            [901 => 0, 902 => 0, 903 => 0], $arrival, $arrival, $arrival + 3600);
        return self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_owner = :owner ORDER BY fleet_id DESC LIMIT 1;',
            [':owner' => $owner['id']]);
    }

    /**
     * Turns the fleet into an ACS of its owner, as the fleet table does, and invites $members.
     */
    private function acs(array $fleet, array $members = []): int
    {
        $user = $GLOBALS['USER'];
        $GLOBALS['USER'] = ['id' => $fleet['fleet_owner']] + $user;
        try {
            $acs = $this->page(ShowFleetTablePage::class)->createACS($fleet['fleet_id'], $fleet);
        } finally {
            $GLOBALS['USER'] = $user;
        }
        foreach ($members as $member) {
            self::$db->insert('INSERT INTO %%USERS_ACS%% SET acsID = :acs, userID = :user;', [':acs' => $acs['id'], ':user' => $member]);
        }
        return (int) $acs['id'];
    }

    public function testALairTakesOneAttackPerPlayer(): void
    {
        $lair = $this->lair();
        $this->assertTrue($this->send($lair));
        $this->assertRefused('fl_lair_attacked', $lair);
        $this->assertTrue($this->send($this->lair()));
    }

    public function testThePlayerAttacksAtMostThreeLairsADay(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($this->send($this->lair()), "lair $i");
        }
        $fourth = $this->lair();
        $this->assertRefused('fl_lair_limit', $fourth);
        $this->assertTrue($this->send($fourth, 6, 0, [210 => 1]));
    }

    public function testTheDailyLimitRollsOver24Hours(): void
    {
        $this->log($this->lair(), TIMESTAMP - 25 * 3600);
        $this->log($this->lair(), TIMESTAMP - 23 * 3600);
        $this->log($this->lair(), TIMESTAMP - 3600);
        $this->assertTrue($this->send($this->lair()));
        $this->assertRefused('fl_lair_limit', $this->lair());
    }

    public function testARecalledFleetDoesNotCount(): void
    {
        $lair = $this->lair();
        $this->assertTrue($this->send($lair));
        $this->assertTrue(FleetFunctions::SendFleetBack($GLOBALS['USER'], $this->latestFleet()['fleet_id']));
        $this->assertTrue($this->send($lair));
    }

    public function testAnAcsCountsOnceAndMoreFleetsInItAreFree(): void
    {
        $lair = $this->lair();
        $this->assertTrue($this->send($lair));
        $group = $this->acs($this->latestFleet());
        $this->assertTrue($this->send($lair, 2, $group));
        $this->assertTrue($this->send($lair, 2, $group));
        for ($i = 1; $i < 3; $i++) {
            $this->assertTrue($this->send($this->lair()), "lair $i");
        }
        $this->assertTrue($this->send($lair, 2, $group));
        $this->assertRefused('fl_lair_attacked', $lair);
        $this->assertRefused('fl_lair_limit', $this->lair());
    }

    public function testAGroupIdNeverMergesWithAFleetId(): void
    {
        $fleet = $this->log($this->lair(), TIMESTAMP + 3600);
        $home = $GLOBALS['PLANET'];
        $lair = $this->lair();
        FleetFunctions::sendFleet([202 => 1], 2, $GLOBALS['USER']['id'], $home['id'], $home['galaxy'], $home['system'],
            $home['planet'], 1, $lair['id_owner'], $lair['id'], $lair['galaxy'], $lair['system'], $lair['planet'], 1,
            [901 => 0, 902 => 0, 903 => 0], TIMESTAMP + 3600, TIMESTAMP + 3600, TIMESTAMP + 7200, $fleet['fleet_id']);
        $this->assertFalse(FleetFunctions::CheckLairQuota($this->lair(), 1, 0));
        $this->log($this->lair(), TIMESTAMP + 3600);
        $this->assertSame('fl_lair_limit', FleetFunctions::CheckLairQuota($this->lair(), 1, 0));
    }

    public function testAnAttackerOfTheLairCannotJoinAnotherAcsThere(): void
    {
        $other = $this->players(2)[1];
        $lair = $this->lair();
        $this->assertTrue($this->send($lair));
        $group = $this->acs($this->log($lair, TIMESTAMP + 3600, 1, $other), [$GLOBALS['USER']['id']]);
        $this->assertRefused('fl_lair_attacked', $lair, 2, $group);

        $fresh = $this->lair();
        $group = $this->acs($this->log($fresh, TIMESTAMP + 3600, 1, $other), [$GLOBALS['USER']['id']]);
        $this->assertTrue($this->send($fresh, 2, $group));
        $this->assertRefused('fl_lair_attacked', $fresh);
    }

    /**
     * Runs $call as $user, as if that player sent the request.
     */
    private function actingAs(array $user, callable $call)
    {
        $current = $GLOBALS['USER'];
        $GLOBALS['USER'] = $user + $current;
        try {
            return $call();
        } finally {
            $GLOBALS['USER'] = $current;
        }
    }

    public function testEveryAcsParticipantSpendsOneOfTheirOwnAttacks(): void
    {
        $leader = $this->players(2)[1];
        $lair = $this->lair();
        $group = $this->acs($this->log($lair, TIMESTAMP + 3600, 1, $leader), [$GLOBALS['USER']['id']]);
        // Invited, the player has all their attacks and may join.
        $notice = FleetFunctions::LairNotice($lair, $group);
        // Attacks spent today (the notice shows those left).
        $this->assertEquals(0, FleetFunctions::LairAttacks($lair, $group)['total']);
        $this->assertSame('', $notice['warning']);
        $this->assertTrue($this->send($lair, 2, $group));

        // The ACS took one attack from each of them, and this lair for both.
        foreach ([$GLOBALS['USER'], $leader] as $player) {
            $this->actingAs($player, function () use ($lair, $player) {
                $this->assertEquals(1, FleetFunctions::LairAttacks($lair, 0)['total'], 'player ' . $player['id']);
                $this->assertSame('fl_lair_attacked', FleetFunctions::CheckLairQuota($lair, 1, 0), 'player ' . $player['id']);
            });
        }
        // More fleets of the joiner in the same ACS stay free, a solo attack on the lair does not.
        $this->assertSame('', FleetFunctions::LairNotice($lair, $group)['warning']);
        $this->assertTrue($this->send($lair, 2, $group));
        $this->assertRefused('fl_lair_attacked', $lair);
        // Two more lairs and the joiner is done for the day; the leader still has two.
        $this->assertTrue($this->send($this->lair()));
        $this->assertTrue($this->send($this->lair()));
        $this->assertRefused('fl_lair_limit', $this->lair());
        $this->actingAs($leader, function () {
            $this->assertFalse(FleetFunctions::CheckLairQuota($this->lair(), 1, 0));
        });
    }

    public function testAJoinerWithoutAttacksLeftIsRefusedAtStepThreeAndWarnedAtStepTwo(): void
    {
        $leader = $this->players(2)[1];
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($this->send($this->lair()));
        }
        $lair = $this->lair();
        $group = $this->acs($this->log($lair, TIMESTAMP + 3600, 1, $leader), [$GLOBALS['USER']['id']]);

        $notice = FleetFunctions::LairNotice($lair, $group);
        // Attacks spent today (the notice shows those left).
        $this->assertEquals(3, FleetFunctions::LairAttacks($lair, $group)['total']);
        $this->assertSame(FleetFunctions::LairQuotaMessage('fl_lair_limit', $lair), $notice['warning']);
        $this->assertRefused('fl_lair_limit', $lair, 2, $group);
        $this->assertEquals(1, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%FLEETS%% WHERE fleet_group = :group;',
            [':group' => $group], 'n'));

        // Step 2 hands the warning of the ACS to its template.
        $this->assigned = [];
        $GLOBALS['_REQUEST'] = ['token' => 'acs-token', 'galaxy' => $lair['galaxy'], 'system' => $lair['system'],
            'planet' => $lair['planet'], 'type' => 1, 'speed' => 10, 'target_mission' => 2, 'fleet_group' => $group];
        $GLOBALS['_SESSION']['fleet']['acs-token'] = ['time' => TIMESTAMP, 'fleet' => [202 => 1], 'fleetRoom' => 5000];
        $page = $this->page(ShowFleetStep2Page::class);
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()
            ->onlyMethods(['loadscript', 'execscript'])->getMock();
        (new ReflectionProperty(ShowFleetStep2Page::class, 'tplObj'))->setValue($page, $tpl);
        $this->callPage($page, 'show');
        $this->assertSame($notice, $this->assigned['lairNotice']);
    }

    public function testAJoinerWhoAlreadyHitTheLairAloneIsRefused(): void
    {
        $leader = $this->players(2)[1];
        $lair = $this->lair();
        $this->assertTrue($this->send($lair));
        $group = $this->acs($this->log($lair, TIMESTAMP + 3600, 1, $leader), [$GLOBALS['USER']['id']]);
        $this->assertSame(FleetFunctions::LairQuotaMessage('fl_lair_attacked', $lair), FleetFunctions::LairNotice($lair, $group)['warning']);
        $this->assertRefused('fl_lair_attacked', $lair, 2, $group);
        // The leader may still add fleets to their own ACS.
        $this->actingAs($leader, function () use ($lair, $group) {
            $this->assertFalse(FleetFunctions::CheckLairQuota($lair, 2, $group));
        });
    }

    public function testAGroupSentToAnotherLairCountsAsAnotherAttack(): void
    {
        $first = $this->lair();
        $this->assertTrue($this->send($first));
        $group = $this->acs($this->latestFleet());
        $home = $GLOBALS['PLANET'];
        // Fleets that carry the group id to other lairs, whatever let them through.
        foreach ([$this->lair(), $this->lair()] as $other) {
            FleetFunctions::sendFleet([202 => 1], 2, $GLOBALS['USER']['id'], $home['id'], $home['galaxy'], $home['system'],
                $home['planet'], 1, $other['id_owner'], $other['id'], $other['galaxy'], $other['system'], $other['planet'], 1,
                [901 => 0, 902 => 0, 903 => 0], TIMESTAMP + 3600, TIMESTAMP + 3600, TIMESTAMP + 7200, $group);
        }
        $this->assertEquals(3, FleetFunctions::LairAttacks($first, 0)['total']);
        $this->assertSame('fl_lair_limit', FleetFunctions::CheckLairQuota($this->lair(), 1, 0));
        $this->assertSame('fl_lair_limit', FleetFunctions::CheckLairQuota($this->lair(), 2, $group));
        // The ACS on its own lair still takes more fleets.
        $this->assertFalse(FleetFunctions::CheckLairQuota($first, 2, $group));
    }

    public function testSpiesNeitherCountNorWait(): void
    {
        $lair = $this->lair();
        $this->log($lair, TIMESTAMP + 3600, 6);
        $this->assertTrue($this->send($lair));
        $this->assertTrue($this->send($lair, 6, 0, [210 => 1]));
        $this->assertFalse(FleetFunctions::CheckLairQuota($lair, 6, 0));
    }

    public function testOtherTargetsAreLeftAlone(): void
    {
        $other = $this->players(2)[1];
        $planet = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $other['id_planet']]);
        for ($i = 0; $i < 6; $i++) {
            $this->log($planet, TIMESTAMP + 3600);
        }
        $this->assertTrue($this->send($this->lair()));

        for ($i = 0; $i < 2; $i++) {
            $this->log($this->lair(), TIMESTAMP + 3600);
        }
        $this->assertSame('fl_lair_limit', FleetFunctions::CheckLairQuota($this->lair(), 1, 0));
        $this->assertFalse(FleetFunctions::CheckLairQuota($planet, 1, 0));
        $this->assertFalse(FleetFunctions::CheckLairQuota($planet, 2, 0));
    }

    public function testTheBashRuleNeverCountsTheSharedLairAccount(): void
    {
        $lairs = [];
        // Six attacks in the last day on lairs of the one account, more than the bash rule allows on any account.
        for ($i = 0; $i < 6; $i++) {
            $lairs[] = $lair = $this->lair();
            $this->log($lair, TIMESTAMP - 3600 * ($i + 1));
        }
        $owner = $this->template['owner_id'];
        $this->assertTrue(FleetFunctions::IsLairAccount($owner));
        $this->assertFalse(FleetFunctions::CheckBash($owner, $lairs[0]));
        $this->assertFalse(FleetFunctions::CheckBash($owner));
        $this->assertFalse(FleetFunctions::CheckBash($owner, ['lair_tier' => $this->template['tier']]));
        // Step 3 refuses on the lair quota, never on the bash rule.
        $this->assertRefused('fl_lair_limit', $this->lair());
        $this->assertNotSame($GLOBALS['LNG']['fl_bash_protection'], $this->message);

        // Any other account still falls under the bash rule.
        $other = $this->players(2)[1];
        $this->assertFalse(FleetFunctions::IsLairAccount($other['id']));
        $planet = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $other['id_planet']]);
        for ($i = 0; $i < 6; $i++) {
            $this->log($planet, TIMESTAMP - 3600 * ($i + 1));
        }
        $this->assertTrue(FleetFunctions::CheckBash($other['id'], $planet));
        $this->assertFalse(FleetFunctions::IsLairAccount(0));
    }

    public function testTheStaffSetsTheDailyAndThePerLairLimits(): void
    {
        $lair = $this->lair();
        $this->log($lair, TIMESTAMP + 3600);
        try {
            $this->setLimits(3, 2);
            $this->assertFalse(FleetFunctions::CheckLairQuota($lair, 1, 0));
            $this->log($lair, TIMESTAMP + 3600);
            $this->assertSame('fl_lair_attacked', FleetFunctions::CheckLairQuota($lair, 1, 0));
            $this->assertStringContainsString('2', FleetFunctions::LairQuotaMessage('fl_lair_attacked', $lair));
            $this->log($this->lair(), TIMESTAMP + 3600);
            $this->assertSame('fl_lair_limit', FleetFunctions::CheckLairQuota($this->lair(), 1, 0));

            // 0 lifts a limit.
            $this->setLimits(0, 0);
            $this->assertFalse(FleetFunctions::CheckLairQuota($lair, 1, 0));
            $this->assertFalse(FleetFunctions::CheckLairQuota($this->lair(), 1, 0));
            $this->assertSame('', FleetFunctions::LairNotice($lair, 0)['left']);
        } finally {
            $this->setLimits(3, 1);
        }
    }

    private function setLimits(int $daily, int $perLair): void
    {
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET daily_attacks = :daily, lair_attacks = :lair WHERE tier = :tier;',
            [':daily' => $daily, ':lair' => $perLair, ':tier' => $this->template['tier']]);
    }

    public function testTheStaffCanFreeTheCorsairFromTheBashRule(): void
    {
        $other = $this->players(2)[1];
        $planet = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $other['id_planet']]);
        for ($i = 0; $i < 6; $i++) {
            $this->log($planet, TIMESTAMP - 3600 * ($i + 1));
        }
        $config = Config::get(1);
        $before = [$config->corsair_bash, $GLOBALS['USER']['class_corsair'] ?? 0];
        try {
            $GLOBALS['USER']['class_corsair'] = 1;
            $config->corsair_bash = 1;
            $this->assertTrue(FleetFunctions::CheckBash($other['id'], $planet));
            $config->corsair_bash = 0;
            $this->assertFalse(FleetFunctions::CheckBash($other['id'], $planet));
            // Only the Corsair is freed.
            $GLOBALS['USER']['class_corsair'] = 0;
            $this->assertTrue(FleetFunctions::CheckBash($other['id'], $planet));
        } finally {
            [$config->corsair_bash, $GLOBALS['USER']['class_corsair']] = $before;
        }
    }

    /**
     * A parallel send of the same player must wait for this request, else both could pass the count.
     */
    public function testTheSenderStaysLockedUntilTheRequestEnds(): void
    {
        $database = [];
        require DATABASE_CONFIG_FILE;
        $other = new PDO("mysql:host={$database['host']};port={$database['port']};dbname={$database['databasename']}",
            $database['user'], $database['userpw'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $other->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $lock = 'SELECT id FROM ' . USERS . ' WHERE id = ' . (int) $GLOBALS['USER']['id'] . ' FOR UPDATE;';

        $other->beginTransaction();
        $other->query($lock);
        $other->rollBack();

        $this->assertTrue($this->send($this->lair()));
        $other->beginTransaction();
        try {
            $other->query($lock);
            $this->fail('The sender row was not locked.');
        } catch (PDOException $e) {
            $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
        } finally {
            $other->rollBack();
        }
    }

    public function testAPauseStopsWhatWouldLandOnAPlayerMeanwhileButNotOnALair(): void
    {
        $config = Config::get(1);
        $planet = $this->lair();
        try {
            [$config->attack_pause_from, $config->attack_pause_to] = [TIMESTAMP, TIMESTAMP + 864000];
            $this->assertTrue($this->send($planet), (string) $this->message);

            self::$db->update('UPDATE %%PLANETS%% SET lair_tier = 0 WHERE id = :id;', [':id' => $planet['id']]);
            $this->assertFalse($this->send($planet));
            $arrival = (int) self::$db->selectSingle('SELECT MAX(fleet_start_time) AS at FROM %%FLEETS%% WHERE fleet_owner = :owner;',
                [':owner' => $GLOBALS['USER']['id']], 'at');
            [$config->attack_pause_from, $config->attack_pause_to] = [$arrival + 60, $arrival + 864000];
            $this->assertTrue($this->send($planet), (string) $this->message);
            [$config->attack_pause_from, $config->attack_pause_to] = [0, 0];
            $this->assertTrue($this->send($planet), (string) $this->message);
        } finally {
            [$config->attack_pause_from, $config->attack_pause_to] = [0, 0];
        }
    }

    public function testSettingAPauseTurnsBackOnlyTheAttacksThatWouldLandInItLater(): void
    {
        $config = Config::get(1);
        $lair = $this->lair();
        $planet = $this->lair();
        $this->assertTrue($this->send($lair), (string) $this->message);
        self::$db->update('UPDATE %%PLANETS%% SET lair_tier = 0 WHERE id = :id;', [':id' => $planet['id']]);
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($this->send($planet), (string) $this->message);
        }
        $ids = array_column(self::$db->select('SELECT fleet_id FROM %%FLEETS%% WHERE fleet_owner = :owner ORDER BY fleet_id DESC LIMIT 4;',
            [':owner' => $GLOBALS['USER']['id']]), 'fleet_id');
        // Newest first: lands in 1 h, in 3 h, after the pause; then the one on the lair, in 3 h.
        foreach ([3600, 10800, 90000, 10800] as $i => $wait) {
            self::$db->update('UPDATE %%FLEETS%% SET fleet_start_time = :at, start_time = :start WHERE fleet_id = :id;',
                [':at' => TIMESTAMP + $wait, ':start' => TIMESTAMP - 60, ':id' => $ids[$i]]);
            self::$db->update('UPDATE %%FLEETS_EVENT%% SET `time` = :at WHERE fleetID = :id;', [':at' => TIMESTAMP + $wait, ':id' => $ids[$i]]);
        }
        try {
            [$config->attack_pause_from, $config->attack_pause_to, $config->attack_pause_recall] = [TIMESTAMP, TIMESTAMP + 86400, 2];
            $this->assertSame(1, AttackPause::recall(1));
            $states = array_map(fn($id) => (int) self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id;',
                [':id' => $id], 'fleet_mess'), $ids);
            $this->assertSame([FLEET_OUTWARD, FLEET_RETURN, FLEET_OUTWARD, FLEET_OUTWARD], $states);
        } finally {
            [$config->attack_pause_from, $config->attack_pause_to] = [0, 0];
        }
    }
}
