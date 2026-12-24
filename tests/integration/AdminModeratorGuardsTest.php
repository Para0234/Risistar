<?php

namespace Risistar\Tests\Integration;

/**
 * Sensitive actions inside admin pages open to moderators stay admin-only on the server. Trap met on S19: the
 * per-page rights were the only check, so staff given one of these pages could delete accounts, ban or edit staff
 * accounts, lock fleets and create administrators.
 *
 * The admin pages end with exit(), so each request runs in a child process; every case has an allowed twin that
 * shows the request does reach the action.
 */
class AdminModeratorGuardsTest extends IntegrationTestCase
{
    private const CHILD = <<<'PHP'
<?php
require $argv[1] . 'tests/bootstrap_integration.php';
final class GuardChild extends Risistar\Tests\Integration\IntegrationTestCase {}
GuardChild::setUpBeforeClass();
require_once ROOT_PATH . 'includes/classes/class.Log.php';
require_once ROOT_PATH . 'includes/classes/AdminInput.class.php';
$spec = json_decode(file_get_contents($argv[2]), true);

$USER = $spec['actor'] + ['universe' => 1, 'timezone' => 'Europe/Paris', 'lang' => 'fr', 'rights' => null];
$LNG = new Language('fr');
$LNG->includeData(['L18N', 'ADMIN', 'TECH', 'CUSTOM', 'INGAME']);
$THEME = new Theme();
(new ReflectionProperty(Universe::class, 'emulatedUniverse'))->setValue(null, 1);
$session = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
$session->userId = $USER['id'];
(new ReflectionProperty(Session::class, 'obj'))->setValue(null, $session);
$GLOBALS['DATABASE'] = new Database_BC();
session_id('admin-guard-test');
$_GET = $spec['get'];
if (isset($_GET['token'])) {
    $_GET['token'] = adminToken();
}
$_POST = $spec['post'];
if ($_POST && !array_key_exists('token', $_POST)) {
    $_POST['token'] = adminToken();
}
$_REQUEST = $_GET + $_POST;
$_SERVER['REQUEST_METHOD'] = $_POST ? 'POST' : 'GET';
register_shutdown_function(function () {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo PHP_EOL . 'DONE';
});
ob_start();
try {
    require ROOT_PATH . 'includes/pages/adm/' . $spec['page'] . '.php';
    fwrite(STDOUT, 'REACHED' . PHP_EOL);
    $spec['page']();
} catch (Throwable $e) {
    fwrite(STDOUT, get_class($e) . ': ' . $e->getMessage() . PHP_EOL);
}
PHP;

    /** @var string[] usernames that a ban case may have written to the ban list */
    private array $banned = [];

    protected function setUp(): void
    {
        $this->requireDatabase();
    }

    protected function tearDown(): void
    {
        foreach ($this->banned as $name) {
            self::$db->delete('DELETE FROM %%BANNED%% WHERE who = :name;', [':name' => $name]);
        }
    }

    /** Runs $page as $actor with the given GET and POST data; returns what the child printed. */
    private function request(string $page, array $actor, array $get, array $post = []): string
    {
        $spec = tempnam(sys_get_temp_dir(), 'guard');
        $script = tempnam(sys_get_temp_dir(), 'guard');
        file_put_contents($spec, json_encode(['page' => $page, 'actor' => $actor, 'get' => $get, 'post' => $post]));
        file_put_contents($script, self::CHILD);
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg(self::rootPath())
                . ' ' . escapeshellarg($spec) . ' 2>&1', $output);
        } finally {
            unlink($script);
            unlink($spec);
        }
        $text = implode(PHP_EOL, $output);
        $this->assertStringContainsString('DONE', $text, $text);

        return $text;
    }

    private static function actor(array $user): array
    {
        return array_intersect_key($user, array_flip(['id', 'username', 'email', 'authlevel']));
    }

    private function user(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $id]) ?: [];
    }

    public function testOnlyAnAdministratorDeletesAnAccount(): void
    {
        [$moderator] = $this->createPlayer(1, AUTH_MOD);
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$player] = $this->createPlayer();

        $this->request('ShowSearchPage', self::actor($moderator), ['token' => true, 'delete' => 'user', 'user' => $player['id']]);
        $this->assertNotEmpty($this->user($player['id']), 'a moderator cannot delete an account');

        $this->request('ShowSearchPage', self::actor($admin), ['delete' => 'user', 'user' => $player['id']]);
        $this->assertNotEmpty($this->user($player['id']));
        $this->request('ShowSearchPage', self::actor($admin), ['token' => true, 'delete' => 'user', 'user' => $player['id']]);
        $this->assertEmpty($this->user($player['id']), 'an administrator can');
    }

    public function testAModeratorBansPlayersButNotStaff(): void
    {
        [$moderator] = $this->createPlayer(1, AUTH_MOD);
        [$staff] = $this->createPlayer(1, AUTH_MOD);
        [$player] = $this->createPlayer();
        $this->banned = [$staff['username'], $player['username']];
        $ban = static fn (array $target) => ['ban_name' => $target['username'], 'bannow' => 1, 'why' => 'test', 'days' => 1];

        $this->request('ShowBanPage', self::actor($moderator), [], $ban($staff));
        $this->assertEquals(0, $this->user($staff['id'])['bana'], 'a moderator cannot ban staff');

        $this->request('ShowBanPage', self::actor($moderator), [], $ban($player));
        $this->assertEquals(1, $this->user($player['id'])['bana'], 'a moderator bans a player');
    }

    public function testOnlyAnAdministratorLocksAFleet(): void
    {
        [$moderator] = $this->createPlayer(1, AUTH_MOD);
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$owner, [$planet]] = $this->createPlayer();
        self::$db->insert('INSERT INTO %%FLEETS%% SET fleet_owner = :owner, fleet_mission = 3, fleet_amount = 1, fleet_array = :ships,
            fleet_universe = 1, fleet_start_time = :time, fleet_start_id = :planet, fleet_end_time = :time, fleet_end_id = :planet,
            fleet_busy = 0;', [':owner' => $owner['id'], ':ships' => '202,1', ':time' => TIMESTAMP + 3600, ':planet' => $planet['id']]);
        $fleetId = (int) self::$db->lastInsertId();
        $busy = fn () => (int) self::$db->selectSingle('SELECT fleet_busy FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $fleetId], 'fleet_busy');

        $this->request('ShowFlyingFleetPage', self::actor($moderator), ['token' => true, 'id' => $fleetId, 'lock' => 1]);
        $this->assertSame(0, $busy(), 'a moderator cannot lock a fleet');

        $this->request('ShowFlyingFleetPage', self::actor($admin), ['id' => $fleetId, 'lock' => 1]);
        $this->assertSame(0, $busy());
        $this->request('ShowFlyingFleetPage', self::actor($admin), ['token' => true, 'id' => $fleetId, 'lock' => 1]);
        $this->assertSame(1, $busy(), 'an administrator can');
    }

    public function testTheCreatorOnlyGivesTheThreeRoles(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        $created = [];
        $create = function (int $authlevel) use ($admin, &$created): ?array {
            $name = 'Guard' . bin2hex(random_bytes(4));
            $created[] = $name;
            $this->request('ShowCreatorPage', self::actor($admin), ['mode' => 'user'], [
                'name' => $name, 'password' => 'secret12', 'password2' => 'secret12',
                'email' => $name . '@example.test', 'email2' => $name . '@example.test', 'authlevel' => $authlevel,
                'galaxy' => $admin['galaxy'], 'system' => $admin['system'], 'planet' => $this->freePosition($admin), 'lang' => 'fr',
            ]);
            return self::$db->selectSingle('SELECT id, authlevel FROM %%USERS%% WHERE username = :name;', [':name' => $name]) ?: null;
        };

        try {
            $this->assertNull($create(AUTH_OPS), 'the legacy Opérateur rank cannot be given');
            $player = $create(AUTH_USR);
            $this->assertNotNull($player, 'a player account is created');
        } finally {
            foreach ($created as $name) {
                $id = self::$db->selectSingle('SELECT id FROM %%USERS%% WHERE username = :name;', [':name' => $name], 'id');
                if ($id) {
                    \PlayerUtil::deletePlayer((int) $id);
                    self::$db->update('UPDATE %%CONFIG%% SET users_amount = users_amount - 1 WHERE uni = 1;');
                }
            }
        }
    }

    public function testTheStaffGradeEditsNoAccount(): void
    {
        [$moderator] = $this->createPlayer(1, AUTH_MOD);
        [$staff] = $this->createPlayer(1, AUTH_MOD);
        [$player] = $this->createPlayer();
        $edit = static fn (array $target) => [
            'id' => $target['id'], 'username' => '', 'password' => '', 'email' => 'changed-' . $target['email'],
            'email_2' => '', 'vacation' => '', 'npc' => '',
        ];

        $this->request('ShowAccountEditorPage', self::actor($moderator), ['edit' => 'personal'], $edit($staff));
        $this->assertSame($staff['email'], $this->user($staff['id'])['email'], 'a moderator cannot edit a staff account');

        $this->request('ShowAccountEditorPage', self::actor($moderator), ['edit' => 'personal'], $edit($player));
        $this->assertSame($player['email'], $this->user($player['id'])['email'], 'nor a player: the editor is read only');
    }

    /** @dataProvider npcChoices */
    public function testPersonalEditorSetsTheNpcFlagOnlyWhenChosen(int $before, string $choice, int $after): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$player] = $this->createPlayer();
        self::$db->update('UPDATE %%USERS%% SET is_corsair = :npc WHERE id = :id;', [':npc' => $before, ':id' => $player['id']]);
        $this->request('ShowAccountEditorPage', self::actor($admin), ['edit' => 'personal'], ['id' => $player['id'], 'npc' => $choice]);
        $this->assertEquals($after, $this->user($player['id'])['is_corsair']);
    }

    public static function npcChoices(): array
    {
        return [[0, 'yes', 1], [1, '', 1], [1, 'no', 0], [0, '', 0]];
    }

    public function testResourceEditorRequiresAnOperationAndAppliesEachDeltaOnce(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [, [$planet]] = $this->createPlayer();
        $get = ['edit' => 'resources'];
        $post = ['id' => $planet['id'], 'metal' => '7'];
        $metal = fn () => (float) self::$db->selectSingle('SELECT metal FROM %%PLANETS%% WHERE id = :id;',
            [':id' => $planet['id']], 'metal');
        $initial = $metal();
        foreach ([[], ['add' => '1'], ['delete' => '1']] as $operation) {
            $this->request('ShowAccountEditorPage', self::actor($admin), $get, $post + $operation);
            $this->assertSame($initial + (isset($operation['add']) ? 7 : 0), $metal());
        }
    }

    public function testVacationSurvivesAnUnrelatedEdit(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$player] = $this->createPlayer();
        $get = ['edit' => 'personal'];
        $post = ['id' => $player['id']];
        $this->request('ShowAccountEditorPage', self::actor($admin), $get,
            $post + ['vacation' => 'yes', 'd' => '', 'h' => '', 'm' => '', 's' => '']);
        $until = $this->user($player['id'])['urlaubs_until'];
        $this->assertGreaterThan(0, $until);
        $email = 'edit-' . $player['id'] . '@example.org';
        $this->request('ShowAccountEditorPage', self::actor($admin), $get, $post + ['email' => $email]);
        $updated = $this->user($player['id']);
        $this->assertSame($email, $updated['email']);
        $this->assertEquals(1, $updated['urlaubs_modus']);
        $this->assertSame($until, $updated['urlaubs_until']);
    }

    public function testPersonalEditIsLoggedWithItsUniverse(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$player] = $this->createPlayer();
        $email = 'logged-' . $player['id'] . '@example.org';
        $this->request('ShowAccountEditorPage', self::actor($admin), ['edit' => 'personal'],
            ['id' => $player['id'], 'email' => $email]);
        $this->assertSame($email, $this->user($player['id'])['email']);
        $log = self::$db->selectSingle('SELECT data, universe FROM %%LOG%% WHERE mode = 1 AND target = :id
            ORDER BY id DESC LIMIT 1;', [':id' => $player['id']]);
        $this->assertNotEmpty($log, 'the change is written to the admin log');
        $this->assertEquals(1, $log['universe']);
        $this->assertSame([['email' => $player['email']], ['email' => $email]], unserialize($log['data']));
    }

    public function testPlanetMoveAndNameAreValidatedBeforeWriting(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$owner, [$planet]] = $this->createPlayer();
        $position = $this->freePosition($owner);
        $get = ['edit' => 'planets'];
        $post = ['id' => $planet['id'], 'change_position' => 'on',
            'g' => $owner['galaxy'], 's' => $owner['system'], 'p' => $position];
        $read = fn () => self::$db->selectSingle('SELECT name, planet FROM %%PLANETS%% WHERE id = :id;',
            [':id' => $planet['id']]);
        $initial = $read();
        $this->request('ShowAccountEditorPage', self::actor($admin), $get, $post + ['name' => str_repeat('x', 21)]);
        $this->assertSame($initial, $read());
        $this->request('ShowAccountEditorPage', self::actor($admin), $get, $post + ['name' => "L'étoile"]);
        $this->assertEquals(['name' => "L'étoile", 'planet' => $position], $read());
        $this->assertEquals($position, $this->user($owner['id'])['planet']);
    }

    public function testPlanetCreationKeepsTheGeneratedSizeWhenOmitted(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        [$owner] = $this->createPlayer();
        $position = $this->freePosition($owner);
        $this->request('ShowCreatorPage', self::actor($admin), ['mode' => 'planet'], [
            'id' => $owner['id'], 'galaxy' => $owner['galaxy'], 'system' => $owner['system'],
            'planet' => $position, 'name' => "L'étoile", 'field_max' => '',
        ]);
        $created = self::$db->selectSingle('SELECT name, field_max FROM %%PLANETS%%
            WHERE id_owner = :owner AND planet = :position AND planet_type = 1;',
            [':owner' => $owner['id'], ':position' => $position]);
        $this->assertNotEmpty($created);
        $this->assertSame("L'étoile", $created['name']);
        $this->assertGreaterThan(0, $created['field_max']);
    }

    private function freePosition(array $user): int
    {
        for ($position = 1; $position <= 15; $position++) {
            if (\PlayerUtil::isPositionFree(1, $user['galaxy'], $user['system'], $position)) {
                return $position;
            }
        }
        $this->fail('No free position in the home system of the creator.');
    }

    public function testInvalidPostTokenIsRefusedBeforeAdminActions(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        foreach (['AccountEditor', 'QuickEditor', 'Ban', 'Creator', 'ChatConfig', 'ConfigBasic', 'ConfigUni',
            'Activation', 'CombatEngine', 'Corsair', 'Expeditions', 'Lairs', 'PostMail', 'Rights', 'Reset'] as $name) {
            $actor = ['id' => $name === 'Reset' ? ROOT_USER : $admin['id']] + self::actor($admin);
            $result = $this->request('Show'.$name.'Page', $actor, ['mode' => 'users'], ['token' => 'invalid']);
            $this->assertStringContainsString('REACHED', $result, $name);
            $this->assertStringContainsString('Permission error!', $result, $name);
        }
    }

    public function testActionLinksNeedTheToken(): void
    {
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        $state = fn () => self::$db->selectSingle('SELECT game_disable, moduls FROM %%CONFIG%% WHERE uni = 1;');
        $before = $state();
        foreach ([['ShowUniversePage', ['action' => $before['game_disable'] ? 'closed' : 'open', 'uniID' => 1]],
            ['ShowModulePage', ['mode' => 'deaktiv', 'id' => 0]], ['ShowModulePage', ['mode' => 'aktiv', 'id' => 0]]] as [$page, $get]) {
            $result = $this->request($page, self::actor($admin), $get);
            $this->assertStringContainsString('REACHED', $result, $page);
            $this->assertStringContainsString('Permission error!', $result, $page);
        }
        $this->assertSame($before, $state());
    }

    public function testTheStaffGradeCannotSaveTheActivationPage(): void
    {
        [$moderator] = $this->createPlayer(1, AUTH_MOD);
        [$admin] = $this->createPlayer(1, AUTH_ADM);
        $post = ['shown' => [], 'enabled' => [], 'visible' => []];
        $this->assertStringContainsString('Permission error!', $this->request('ShowActivationPage', self::actor($moderator), [], $post));
        $this->assertStringNotContainsString('Permission error!', $this->request('ShowActivationPage', self::actor($admin), [], $post));
    }
}
