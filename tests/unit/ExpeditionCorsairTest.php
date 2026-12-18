<?php

namespace Risistar\Tests\Unit;

use ExpeditionCorsair;

require_once __DIR__.'/../../includes/classes/ExpeditionRules.class.php';
require_once __DIR__.'/../../includes/classes/ExpeditionCorsair.class.php';

class ExpeditionCorsairTest extends UnitTestCase
{
    private $prices = [
        207 => ['cost' => [901 => 45000, 902 => 15000, 903 => 0]],       // 60,000
        226 => ['cost' => [901 => 1, 902 => 1, 903 => 5000000]],         // ignored by the pirates
        280 => ['cost' => [901 => 12000, 902 => 2000, 903 => 12000]],    // 26,000
    ];

    /** A draw that always returns the given value inside its range. */
    private function fixed(int $value): callable
    {
        return static fn (int $min, int $max): int => max($min, min($max, $value));
    }

    public function testTheShareOfEncountersFollowsTheSetting(): void
    {
        self::assertFalse(ExpeditionCorsair::rolled(['corsair_pct' => 0], $this->fixed(1)));
        self::assertTrue(ExpeditionCorsair::rolled(['corsair_pct' => 100], $this->fixed(10000)));
        // 0.75 %: the first 75 draws out of 10,000.
        self::assertTrue(ExpeditionCorsair::rolled(['corsair_pct' => 0.75], $this->fixed(75)));
        self::assertFalse(ExpeditionCorsair::rolled(['corsair_pct' => 0.75], $this->fixed(76)));
    }

    public function testTheFleetIsCorvettesWorthTheShareOfTheExpedition(): void
    {
        // 100 Destroyers = 6 M; at 65 %, 3.9 M of Corvettes at 26,000 = 150. The ignored ships do not count.
        $fleet = ExpeditionCorsair::fleet([207 => 100, 226 => 5], $this->prices, 65, $this->fixed(1));
        self::assertSame([280 => 150], $fleet);
        self::assertSame([280 => 1], ExpeditionCorsair::fleet([207 => 0], $this->prices, 150, $this->fixed(1)));
    }
}
