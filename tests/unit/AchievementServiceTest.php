<?php

namespace Risistar\Tests\Unit;

use AchievementCatalog;
use AchievementService;

class AchievementServiceTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath().'includes/classes/AchievementService.class.php';
    }

    public function testSeriesExposeOnlyTheNextTierEvenWhenAllRequirementsAreMet(): void
    {
        $series = array_filter(AchievementCatalog::categories(), fn ($category) => $category['progressive']);
        $this->assertNotEmpty($series);
        foreach ($series as $key => $category) {
            $flags = [];
            $facts = end($category['tiers'])['needs'];
            foreach ($category['tiers'] as $number => $tier) {
                $view = AchievementService::evaluate($flags, $facts, 0)[$key];
                $this->assertFalse($view['complete']);
                $this->assertSame(1, $view['ready']);
                $this->assertSame(array_keys($category['tiers']), array_keys($view['items']));
                $this->assertTrue($view['items'][$number]['claimable']);
                foreach ($view['items'] as $n => $it) {
                    if ($n > $number) {
                        $this->assertTrue(!empty($it['locked']), "$key tier $n should be locked");
                        $this->assertFalse($it['claimable']);
                        $this->assertArrayNotHasKey('needs', $it);
                        $this->assertArrayNotHasKey('flag', $it);
                    }
                }
                $this->assertArrayNotHasKey('total', $view);
                foreach ($tier['needs'] as $field => $minimum) {
                    $below = [$field => $minimum - 1] + $facts;
                    $this->assertSame(0, AchievementService::evaluate($flags, $below, 0)[$key]['ready']);
                }
                $flags['achievements_'.$key.$number] = 1;
            }
            $completed = AchievementService::evaluate($flags, [], 0)[$key];
            $this->assertTrue($completed['complete']);
            $this->assertSame(0, $completed['ready']);
        }
    }

    public function testSecretsAreRedactedUntilEligibleAndStayRevealedAfterClaim(): void
    {
        foreach ([3, 4] as $number) {
            $item = fn ($user) => AchievementService::evaluate($user, [], 0)['community']['items'][$number];
            $this->assertSame(['title', 'claimed', 'claimable', 'hint'], array_keys($item([])));
            $needs = AchievementCatalog::categories()['community']['tiers'][$number]['needs'];
            $eligible = $item($needs);
            $this->assertTrue($eligible['claimable']);
            $this->assertArrayNotHasKey('hint', $eligible);
            $claimed = $item([$eligible['flag'] => 1]);
            $this->assertSame($needs, $claimed['needs']);
            $this->assertTrue($claimed['claimed']);
            $this->assertFalse($claimed['claimable']);
        }
    }

    public function testTimeIsStrictAndPriorClaimsCountTowardsThePair(): void
    {
        $now = 100;
        $build = $now + AchievementCatalog::BUILD_HOURS * 3600;
        $research = $now + AchievementCatalog::RESEARCH_HOURS * 3600;
        $ready = fn ($user, $end, $parallel = 0) => AchievementService::evaluate($user, ['b_building' => $end, 'active_build_planets' => $parallel], $now)['time']['ready'];
        $this->assertSame(0, $ready(['b_tech' => $research], $build, 9));
        // time1 stays hidden until at least one of time2/time3/time4 is claimed.
        $this->assertSame(3, $ready(['b_tech' => $research + 1], $build + 1, 10));
        $timeLocked = AchievementService::evaluate(['b_tech' => $research + 1], ['b_building' => $build + 1, 'active_build_planets' => 10], $now)['time']['items'][1];
        $this->assertTrue(!empty($timeLocked['locked']));
        $this->assertArrayNotHasKey('needs', $timeLocked);
        $this->assertSame(3, $ready(['b_tech' => $research + 1, 'achievements_time2' => 1], 0, 10));
        $this->assertSame(0, $ready(['achievements_time2' => 1, 'achievements_time3' => 1], 0, 9));
        $this->assertSame(1, $ready(['achievements_time2' => 1, 'achievements_time3' => 1, 'achievements_time4' => 1], 0, 0));

        // planet4 stays locked (title only) until planet1, planet2 and planet3 are all claimed.
        $pLocked = AchievementService::evaluate(['achievements_planet1' => 1, 'achievements_planet2' => 1], [], $now)['planet']['items'][4];
        $this->assertTrue(!empty($pLocked['locked']));
        $this->assertArrayNotHasKey('needs', $pLocked);
        $pShown = AchievementService::evaluate(['achievements_planet1' => 1, 'achievements_planet2' => 1, 'achievements_planet3' => 1], [], $now)['planet']['items'][4];
        $this->assertEmpty($pShown['locked'] ?? false);
        $this->assertArrayHasKey('needs', $pShown);
    }

    public function testLaboratoryRequiresAllOptimizationsAndEitherOfficer(): void
    {
        $tiers = AchievementCatalog::categories()['lab']['tiers'];
        $items = fn ($user) => AchievementService::evaluate($user, [], 0)['lab']['items'];
        $this->assertTrue($items($tiers[1]['needs'])[1]['claimable']);
        foreach ($tiers[1]['needs'] as $key => $level) {
            $this->assertFalse($items([$key => $level - 1] + $tiers[1]['needs'])[1]['claimable']);
        }
        $gravity = $tiers[3]['needs']['graviton_tech'];
        $this->assertFalse($items(['graviton_tech' => $gravity - 1])[3]['claimable']);
        $this->assertTrue($items(['graviton_tech' => $gravity])[3]['claimable']);
        $this->assertFalse($items([])[4]['claimable']);
        foreach (['rpg_empereur', 'rpg_horus'] as $officer) {
            $this->assertTrue($items([$officer => 1])[4]['claimable']);
        }
    }

    public function testTimeAchievementsRemainClaimableWhenTotalQueueDurationExceedsThreshold(): void
    {
        $now = 1000000;
        // 13h build with only 5 minutes left: remaining time < 12h, but total duration > 12h -> claimable!
        $buildQueue = serialize([[1, 20, 13 * 3600, $now + 300, 'build']]);
        $this->assertSame(13 * 3600, AchievementService::activeQueueDuration($buildQueue));

        // 25h research with only 10 minutes left: remaining time < 24h, but total duration > 24h -> claimable!
        $techQueue = serialize([[124, 15, 25 * 3600, $now + 600, 'build']]);
        $this->assertSame(25 * 3600, AchievementService::activeQueueDuration($techQueue));

        $eval = AchievementService::evaluate(
            ['b_tech' => $now + 600, 'b_tech_queue' => $techQueue],
            ['b_building' => $now + 300, 'max_build_duration' => AchievementService::activeQueueDuration($buildQueue)],
            $now
        );
        $this->assertTrue($eval['time']['items'][2]['claimable'], 'long build claimable near completion');
        $this->assertTrue($eval['time']['items'][3]['claimable'], 'long research claimable near completion');
        $this->assertTrue(!empty($eval['time']['items'][1]['locked']), 'combined time locked until one prior tier is claimed');
        $evalRevealed = AchievementService::evaluate(
            ['achievements_time2' => 1, 'achievements_time4' => 1, 'b_tech' => $now + 600, 'b_tech_queue' => $techQueue],
            ['b_building' => 0, 'max_build_duration' => 0],
            $now
        );
        $this->assertTrue($evalRevealed['time']['items'][1]['claimable'], 'combined time claimable once revealed');

        // Expired queue (b_building <= now) is not claimable.
        $expired = AchievementService::evaluate(
            ['b_tech' => $now - 10, 'b_tech_queue' => $techQueue],
            ['b_building' => $now - 10, 'max_build_duration' => 13 * 3600],
            $now
        );
        $this->assertFalse($expired['time']['items'][2]['claimable']);
        $this->assertFalse($expired['time']['items'][3]['claimable']);
    }
}
