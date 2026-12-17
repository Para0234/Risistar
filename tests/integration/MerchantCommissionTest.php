<?php

namespace Risistar\Tests\Integration;

use Config;
use RuntimeException;
use ShowTraderPage;

/**
 * Integration tests for the Merchant fee taken on resource trades.
 */
class MerchantCommissionTest extends GamePageTestCase
{
    private const START = 1000000;

    private array $config = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowTraderPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $config = Config::get(1);
        foreach (['trader_fee', 'darkmatter_cost_trader'] as $key) {
            $this->config[$key] = $config->$key;
        }
        $config->darkmatter_cost_trader = 750;
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $this->refill();
    }

    protected function tearDown(): void
    {
        foreach ($this->config as $key => $value) {
            Config::get(1)->$key = $value;
        }
        parent::tearDown();
    }

    private function refill(): void
    {
        foreach (['metal', 'crystal', 'deuterium'] as $name) {
            $GLOBALS['PLANET'][$name] = self::START;
        }
        $GLOBALS['USER']['darkmatter'] = 10000;
    }

    private function stub(string $class)
    {
        $page = $this->getMockBuilder($class)->disableOriginalConstructor()
            ->onlyMethods(['assign', 'display', 'redirectTo', 'printMessage'])->getMock();
        $page->method('display')->willThrowException(new RuntimeException('page-stopped'));
        $page->method('redirectTo')->willThrowException(new RuntimeException('page-stopped'));
        $page->method('printMessage')->willReturnCallback(function ($message) {
            $this->message = $message;
            throw new RuntimeException('page-stopped');
        });
        return $page;
    }

    private function trade(int $sold, int $bought, $amount): void
    {
        $this->message = null;
        $GLOBALS['_REQUEST'] = ['resource' => $sold, 'trade' => [$bought => (string) $amount]];
        $this->callPage($this->stub(ShowTraderPage::class), 'send');
    }

    private function resources(): array
    {
        return [901 => $GLOBALS['PLANET']['metal'], 902 => $GLOBALS['PLANET']['crystal'],
            903 => $GLOBALS['PLANET']['deuterium'], 921 => $GLOBALS['USER']['darkmatter']];
    }

    public static function directions(): array
    {
        // Sold resource, bought resource, price of 700 bought units at a 30 % fee.
        return [
            'metal for crystal' => [901, 902, 2000],
            'metal for deuterium' => [901, 903, 4000],
            'crystal for metal' => [902, 901, 500],
            'crystal for deuterium' => [902, 903, 2000],
            'deuterium for metal' => [903, 901, 250],
            'deuterium for crystal' => [903, 902, 500],
        ];
    }

    /** @dataProvider directions */
    public function testFeeComesOutOfWhatThePlayerGets(int $sold, int $bought, int $price): void
    {
        Config::get(1)->trader_fee = 30;

        $this->trade($sold, $bought, 700);

        $this->assertSame($GLOBALS['LNG']['tr_exchange_done'], $this->message);
        $expected = [901 => self::START, 902 => self::START, 903 => self::START, 921 => 10000 - 750];
        $expected[$sold] -= $price;
        $expected[$bought] += 700;
        $this->assertEquals($expected, $this->resources());
    }

    public function testPriceIsRoundedUp(): void
    {
        Config::get(1)->trader_fee = 30;

        // 1 deuterium is worth 4 metal, 4 / 0.7 = 5.71.
        $this->trade(901, 903, 1);

        $this->assertEquals(self::START - 6, $GLOBALS['PLANET']['metal']);
        $this->assertEquals(self::START + 1, $GLOBALS['PLANET']['deuterium']);
    }

    public function testNoFeeTradesAtTheFullRate(): void
    {
        Config::get(1)->trader_fee = 0;

        $this->trade(901, 903, 1000);
        $this->assertEquals([901 => self::START - 4000, 902 => self::START, 903 => self::START + 1000, 921 => 9250],
            $this->resources());

        $this->refill();
        $this->trade(903, 901, 3);
        $this->assertEquals([901 => self::START + 3, 902 => self::START, 903 => self::START - 0.75, 921 => 9250],
            $this->resources());
    }

    public function testTradeNeedsTheFeeToo(): void
    {
        Config::get(1)->trader_fee = 30;
        $GLOBALS['PLANET']['metal'] = 3999;

        $this->trade(901, 903, 700);

        $this->assertSame(sprintf($GLOBALS['LNG']['tr_not_enought'], $GLOBALS['LNG']['tech'][901]), $this->message);
        $this->assertEquals([901 => 3999, 902 => self::START, 903 => self::START, 921 => 10000], $this->resources());
    }

    public function testRefusedTradeWithTheFeeChangesNothing(): void
    {
        Config::get(1)->trader_fee = 30;
        // 2,000 + 4,000 metal with the fee, 1,400 + 2,800 without it.
        $GLOBALS['PLANET']['metal'] = 5000;
        $this->message = null;
        $GLOBALS['_REQUEST'] = ['resource' => 901, 'trade' => [902 => '700', 903 => '700']];

        $this->callPage($this->stub(ShowTraderPage::class), 'send');

        $this->assertSame(sprintf($GLOBALS['LNG']['tr_not_enought'], $GLOBALS['LNG']['tech'][901]), $this->message);
        $this->assertEquals([901 => 5000, 902 => self::START, 903 => self::START, 921 => 10000], $this->resources());
    }

    /** The Marchand ability lowers both the fee and the dark matter paid per trade. */
    public function testMarchandTradesWithALowerFeeAndDarkMatterCost(): void
    {
        Config::get(1)->trader_fee = 20;
        $GLOBALS['USER'][$GLOBALS['resource'][\ClassAbilities::TRADER]] = \ClassAbilities::MAX_LEVEL;
        $fee = \ClassAbilities::traderFee(20, $GLOBALS['USER']);
        $darkMatter = \ClassAbilities::traderDarkMatterCost(750, $GLOBALS['USER']);
        $this->assertLessThan(20, $fee);
        $this->assertLessThan(750, $darkMatter);
        $this->assertEquals($fee, ShowTraderPage::getFee($GLOBALS['USER']));
        $this->assertSame($darkMatter, ShowTraderPage::getDarkMatterCost($GLOBALS['USER']));

        $this->trade(901, 902, 700);

        $this->assertSame($GLOBALS['LNG']['tr_exchange_done'], $this->message);
        $this->assertEquals([901 => self::START - ShowTraderPage::getPrice(700, 2, $fee), 902 => self::START + 700,
            903 => self::START, 921 => 10000 - $darkMatter], $this->resources());
    }
}
