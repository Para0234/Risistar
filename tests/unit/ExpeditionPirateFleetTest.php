<?php

namespace Risistar\Tests\Unit;

use ExpeditionPirateFleet;

require_once __DIR__.'/../../includes/classes/ExpeditionPirateFleet.class.php';

class ExpeditionPirateFleetTest extends UnitTestCase
{
    // Synthetic costs for deterministic rounding and equal-budget fixtures.
    private $prices = [
        202 => ['cost' => [901 => 2000, 902 => 2000, 903 => 0]],          // 4,000
        203 => ['cost' => [901 => 6000, 902 => 6000, 903 => 0]],          // 12,000
        222 => ['cost' => [901 => 30000, 902 => 40000, 903 => 40000]],    // 110,000
        224 => ['cost' => [901 => 40000, 902 => 14000, 903 => 5000]],     // 59,000
        226 => ['cost' => [901 => 1, 902 => 1, 903 => 5000000]],
        233 => ['cost' => [901 => 10000000, 902 => 4000000, 903 => 2000000]],      // 16 M
        238 => ['cost' => [901 => 10000000000000, 902 => 10000000000000, 903 => 0]],
        240 => ['cost' => [901 => 2000, 902 => 1000, 903 => 0]],          // 3,000
        242 => ['cost' => [901 => 16000, 902 => 7000, 903 => 2000]],      // 25,000
        251 => ['cost' => [901 => 80000, 902 => 30000, 903 => 0]],        // 110,000
        252 => ['cost' => [901 => 40000, 902 => 42500, 903 => 50000]],    // 132,500
        245 => ['cost' => [901 => 60000, 902 => 60000, 903 => 17000]],    // 137,000
        246 => ['cost' => [901 => 10000000, 902 => 2000000, 903 => 1500000]],      // 13.5 M
        255 => ['cost' => [901 => 375000000, 902 => 130000000, 903 => 60000000]],  // 565 M
        235 => ['cost' => [901 => 30000, 902 => 20000, 903 => 0]],        // 50,000 (test price)
        237 => ['cost' => [901 => 30000, 902 => 20000, 903 => 0]],        // 50,000 (test price)
        280 => ['cost' => [901 => 20000, 902 => 0, 903 => 30000]],        // 50,000 (test price)
    ];

    /** Never rounds up: generate() then spends a given budget the same way every time. */
    private function roundDown(): callable
    {
        return function (int $min, int $max): int {
            return $max;
        };
    }

    private function sequence(array $values): callable
    {
        return function (int $min, int $max) use (&$values): int {
            self::assertNotEmpty($values, 'Asked for more draws than the test planned.');
            $value = array_shift($values);
            self::assertGreaterThanOrEqual($min, $value);
            self::assertLessThanOrEqual($max, $value);
            return $value;
        };
    }

    public function testTemplateSharesAndWeightsAreValid(): void
    {
        self::assertSame(array_keys(ExpeditionPirateFleet::TEMPLATES), array_keys(ExpeditionPirateFleet::TEMPLATE_ODDS));
        foreach (ExpeditionPirateFleet::TEMPLATES as $name => $template) {
            self::assertSame(100, array_sum($template), $name);
        }
        self::assertGreaterThan(0, min(ExpeditionPirateFleet::TEMPLATE_ODDS));
        self::assertGreaterThan(0, min(ExpeditionPirateFleet::SIZE_BANDS));
    }

    public function testPirateTemplatesReferenceFleetUnits(): void
    {
        $ships = [];
        foreach (ExpeditionPirateFleet::TEMPLATES as $template) {
            $ships = array_merge($ships, array_keys($template));
        }
        $ships = array_unique(array_merge($ships, ExpeditionPirateFleet::FILLER_LADDER, array_keys(ExpeditionPirateFleet::FALLBACK)));
        $ships = array_merge($ships, array_keys(ExpeditionPirateFleet::CARGO));
        // Every pirate ship is a fleet unit of the game data.
        $install = file_get_contents(self::rootPath() . 'install/install.sql');
        foreach ($ships as $ship) {
            self::assertMatchesRegularExpression("/^\($ship, '\w+', 200, /m", $install, "ship $ship");
        }
    }

    private static function cost(array $fleet, array $prices): float
    {
        $points = 0;
        foreach ($fleet as $ship => $amount) {
            $points += $amount * array_sum($prices[$ship]['cost']);
        }
        return $points;
    }

    public function testEveryTemplateSpendsTheBudgetAndTheLeftoverGoesDownTheLadder(): void
    {
        // 1,000 and 1,100 Petits Transporteurs are 4 M and 4.4 M points.
        foreach (array_keys(ExpeditionPirateFleet::TEMPLATES) as $name) {
            foreach ([[1000, 25], [1100, 50], [1000, 150]] as [$transporters, $percent]) {
                $budget = $transporters * 4000 * $percent / 100 * ExpeditionPirateFleet::STRENGTH / 100;
                $pirates = ExpeditionPirateFleet::generate([202 => $transporters], $this->prices, $percent, $name, $this->roundDown());
                $spent = self::cost($pirates, $this->prices);
                // After rounding down: the spend is the budget within one of each ship it buys.
                $oneOfEach = array_sum(array_map(function ($ship) { return array_sum($this->prices[$ship]['cost']); }, array_unique(array_merge(array_keys(ExpeditionPirateFleet::TEMPLATES[$name]), array_keys(ExpeditionPirateFleet::CARGO), ExpeditionPirateFleet::FILLER_LADDER))));
                self::assertEqualsWithDelta($budget, $spent, $oneOfEach, "$name $percent %");
                $template = ExpeditionPirateFleet::TEMPLATES[$name];
                if (!array_intersect_key($template, ExpeditionPirateFleet::CARGO)) {
                    $share = (100 - array_sum(ExpeditionPirateFleet::CARGO)) / 100;
                    $template = array_map(fn ($value) => $value * $share, $template) + ExpeditionPirateFleet::CARGO;
                }
                foreach ($template as $ship => $share) {
                    if ($budget * $share / 100 >= array_sum($this->prices[$ship]['cost'])) {
                        self::assertArrayHasKey($ship, $pirates, "$name $percent % ship $ship");
                    }
                }
            }
        }
    }

    public function testTinyExpeditionUsesTheFallback(): void
    {
        foreach (array_keys(ExpeditionPirateFleet::TEMPLATES) as $name) {
            self::assertSame(ExpeditionPirateFleet::FALLBACK, ExpeditionPirateFleet::generate([240 => 1], $this->prices, 5, $name, $this->roundDown()));
        }
    }

    public function testTemplateWeightsRespectProgression(): void
    {
        $early = ExpeditionPirateFleet::templateWeights(0, 50);
        self::assertSame(ExpeditionPirateFleet::LIGHT, array_keys($early));
        $late = ExpeditionPirateFleet::templateWeights(PHP_INT_MAX, 50);
        self::assertSame(array_keys(ExpeditionPirateFleet::TEMPLATES), array_keys($late));
        $last = [];
        [$from] = ExpeditionPirateFleet::REGULAR_RANGE;
        [, $capitalTo] = ExpeditionPirateFleet::CAPITAL_RANGE;
        self::assertSame($early, ExpeditionPirateFleet::templateWeights($from, 50));
        self::assertSame($late, ExpeditionPirateFleet::templateWeights($capitalTo, 50));
        foreach (range(0, $capitalTo, 1000) as $points) {
            $weights = ExpeditionPirateFleet::templateWeights($points, 50);
            $sizes = ExpeditionPirateFleet::sizeWeights($points);
            foreach ($last as $key => $weight) {
                self::assertGreaterThanOrEqual($weight, ($weights + $sizes)[$key]);
            }
            $last = $weights + $sizes;
        }
    }

    public function testDrawsRespectEveryWeightBoundary(): void
    {
        foreach ([0, 30000, 80000, 200000] as $points) {
            $end = 0;
            foreach (ExpeditionPirateFleet::sizeWeights($points) as $size => $weight) {
                $end += $weight;
                self::assertSame($size, ExpeditionPirateFleet::rollSize($points, $this->sequence([$end])));
                $last = 0;
                foreach (ExpeditionPirateFleet::templateWeights($points, $size) as $name => $odds) {
                    $last += $odds;
                    self::assertSame($name, ExpeditionPirateFleet::rollTemplate($points, $size, $this->sequence([$last])));
                }
            }
        }
    }
}
