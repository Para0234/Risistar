<?php

namespace Risistar\Tests\Integration;

use DmMailCronjob;
use ReflectionMethod;
use ReflectionProperty;
use ResourceUpdate;
use ShowBuildingsPage;

/**
 * The Boîte aux Lettres (135) is a building of the home planet that only the 23:00 round raises.
 */
class PostMailBuildingTest extends GamePageTestCase
{
    private const POST_MAIL = 135;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/cronjob/DmMailCronjob.class.php';
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
        require_once self::rootPath() . 'includes/pages/game/ShowBuildingsPage.class.php';
    }

    public function testTheRoundFillsTheHomePlanetGaugeWithTheDarkMatterKept(): void
    {
        [$saver, $spender] = $this->players(2);
        $this->setBox($saver, 3, 300);
        $this->setBox($spender, 3, 150);
        // ClearCache() empties cache/ and cache/templates/, which the templates create on a server.
        if (!is_dir(self::rootPath() . 'cache/templates')) {
            mkdir(self::rootPath() . 'cache/templates', 0777, true);
        }

        (new DmMailCronjob())->run();

        $this->assertSame([4, 0, 400], $this->box($saver));
        $this->assertSame([3, 150, 300], $this->box($spender));

        // The spender keeps half again: the gauge is full at the second round.
        self::$db->update('UPDATE %%USERS%% SET darkmatter = 150 WHERE id = :id;', [':id' => $spender['id']]);
        (new DmMailCronjob())->run();

        $this->assertSame([4, 0, 400], $this->box($spender));
        $others = self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%%
            WHERE id_owner IN (:a, :b) AND id NOT IN (:homeA, :homeB) AND post_mail != 0;', [
            ':a' => $saver['id'], ':b' => $spender['id'],
            ':homeA' => $saver['id_planet'], ':homeB' => $spender['id_planet'],
        ], 'n');
        $this->assertSame(0, (int) $others, 'only the home planet holds the box');
    }

    public function testThePlayerCanNeitherBuildNorDemolishIt(): void
    {
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['USER']['factor'] = getFactors($GLOBALS['USER']);
        $GLOBALS['USER']['hof'] = 0;
        $GLOBALS['PLANET']['post_mail'] = 2;
        $GLOBALS['PLANET']['b_building'] = 0;
        $GLOBALS['PLANET']['b_building_id'] = '';
        $GLOBALS['PLANET']['b_hangar_id'] = '';
        $page = $this->page(ShowBuildingsPage::class);
        (new ReflectionProperty(ShowBuildingsPage::class, 'ecoObj'))->setValue($page, new ResourceUpdate());
        $add = new ReflectionMethod(ShowBuildingsPage::class, 'AddBuildingToQueue');

        $add->invoke($page, self::POST_MAIL, true);
        $add->invoke($page, self::POST_MAIL, false);

        $this->assertEmpty($GLOBALS['PLANET']['b_building_id']);
        $this->assertSame(2, (int) $GLOBALS['PLANET']['post_mail']);
    }

    private function setBox(array $user, int $level, int $darkMatter): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET post_mail = :level WHERE id = :id;',
            [':level' => $level, ':id' => $user['id_planet']]);
        self::$db->update('UPDATE %%USERS%% SET darkmatter = :dm, post_mail_progress = 0 WHERE id = :id;',
            [':dm' => $darkMatter, ':id' => $user['id']]);
    }

    /** @return array{int, int, int} level of the home planet box, gauge and dark matter of the player */
    private function box(array $user): array
    {
        $level = self::$db->selectSingle('SELECT post_mail FROM %%PLANETS%% WHERE id = :id;', [':id' => $user['id_planet']], 'post_mail');
        $row = self::$db->selectSingle('SELECT darkmatter, post_mail_progress FROM %%USERS%% WHERE id = :id;', [':id' => $user['id']]);

        return [(int) $level, (int) $row['post_mail_progress'], (int) $row['darkmatter']];
    }

    public function testTheRoundFollowsTheModeOfTheUniverse(): void
    {
        [$spender] = $this->players(1);
        $this->setBox($spender, 3, 0);
        if (!is_dir(self::rootPath() . 'cache/templates')) {
            mkdir(self::rootPath() . 'cache/templates', 0777, true);
        }
        $config = \Config::get(1);
        $mode = $config->post_mail_mode;
        $config->post_mail_mode = DmMailCronjob::MODE_DAILY;
        try {
            (new DmMailCronjob())->run();
        } finally {
            $config->post_mail_mode = $mode;
        }

        // Everything spent, a level all the same.
        $this->assertSame([4, 0, 400], $this->box($spender));
    }
}
