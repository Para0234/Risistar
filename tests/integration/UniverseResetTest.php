<?php

namespace Risistar\Tests\Integration;

/**
 * The reset page ends with exit(), so it runs in a child process inside a transaction it never commits.
 */
class UniverseResetTest extends IntegrationTestCase
{
    private const CHILD = <<<'PHP'
<?php
require $argv[1] . 'tests/bootstrap_integration.php';
final class ResetChild extends Risistar\Tests\Integration\IntegrationTestCase {}
ResetChild::setUpBeforeClass();

$resource += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
$reslist['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
$USER = ['id' => ROOT_USER, 'authlevel' => AUTH_ADM, 'universe' => 1, 'timezone' => 'Europe/Paris'];
$LNG = new Language('fr');
$LNG->includeData(['L18N', 'ADMIN', 'TECH', 'CUSTOM']);
$THEME = new Theme();
(new ReflectionProperty(Universe::class, 'emulatedUniverse'))->setValue(null, 1);
$db = $GLOBALS['DATABASE'] = new Database_BC();
$db->begin_transaction();
$id = (int) $argv[2];
$officers = $argv[3] === 'ofis';
if ($officers) {
    $db->query('UPDATE '.USERS.' SET class_corsair = 1, class_explorer = 1 WHERE id = '.$id);
}
$game = Database::get();
$game->beginTransaction();
if (!$officers) {
    $game->update('UPDATE %%USERS%% SET darkmatter = 0, post_mail_progress = 75 WHERE id = :id', [':id' => $id]);
    $game->update('UPDATE %%PLANETS%% SET post_mail = 4 WHERE id_owner = :id', [':id' => $id]);
}
register_shutdown_function(function () use ($db, $id, $game, $officers) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if ($officers) {
        $state = $db->getFirstRow('SELECT class_corsair, class_explorer FROM '.USERS.' WHERE id = '.$id);
    } else {
        require_once ROOT_PATH.'includes/classes/cronjob/DmMailCronjob.class.php';
        (new DmMailCronjob())->run();
        $state = $game->selectSingle('SELECT p.post_mail, u.post_mail_progress, u.darkmatter FROM %%USERS%% u
            JOIN %%PLANETS%% p ON p.id = u.id_planet WHERE u.id = :id', [':id' => $id]);
    }
    echo PHP_EOL . json_encode($state);
    $game->rollBack();
    $db->rollback();
});
$_POST = array_fill_keys(['alliances', 'banneds', 'dark', 'defenses', 'edif', 'edif_l', 'edif_p', 'fleets',
    'friends', 'h_d', 'inves', 'inves_c', 'messages', 'moons', 'notes', 'planets', 'players', 'resources',
    'rw', 'ships', 'statpoints'], '');
$_POST[$argv[3]] = 'on';
session_id('universe-reset-test');
$_POST['token'] = adminToken();
ob_start();
require ROOT_PATH . 'includes/pages/adm/ShowResetPage.php';
try {
    ShowResetPage();
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL);
}
PHP;

    public static function resets(): array
    {
        return [
            'officers clear Corsair too' => ['ofis', ['class_corsair' => 0, 'class_explorer' => 0]],
            'buildings preserve the daily round' => ['edif_p', ['post_mail' => 1, 'post_mail_progress' => 0, 'darkmatter' => 100]],
        ];
    }

    /** @dataProvider resets */
    public function testReset(string $action, array $expected): void
    {
        $this->requireDatabase();
        $id = (int) self::$db->selectSingle('SELECT id FROM %%USERS%% WHERE universe = 1 AND authlevel = 0 ORDER BY id LIMIT 1;', [], 'id');
        $script = tempnam(sys_get_temp_dir(), 'reset');
        file_put_contents($script, self::CHILD);
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg(self::rootPath()) . ' ' . $id . ' ' . $action . ' 2>&1', $output);
        } finally {
            unlink($script);
        }
        $this->assertEquals($expected, json_decode((string) end($output), true), implode(PHP_EOL, $output));
        $this->assertEquals(0, self::$db->selectSingle('SELECT class_corsair FROM %%USERS%% WHERE id = :id;', [':id' => $id], 'class_corsair'));
    }
}
