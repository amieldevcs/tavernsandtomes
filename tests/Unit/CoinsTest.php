<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\Coin;
use App\Services\Inventory\Coins;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CoinsTest extends TestCase
{
    public function test_an_amount_is_split_downwards_from_the_named_coin(): void
    {
        $this->assertEquals(['gp' => 1234, 'sp' => 5, 'cp' => 6], Coins::split(123_456));
        $this->assertEquals(['pp' => 2, 'gp' => 5], Coins::split(2500, Coin::Platinum));
        $this->assertEquals(['sp' => 100], Coins::split(1000, Coin::Silver));
        $this->assertEquals(['cp' => -70], Coins::split(-70, Coin::Copper));
    }

    /**
     * @param  array<string, int>  $have
     * @param  array<string, int>  $left
     * @param  array<string, int>  $handed
     */
    #[DataProvider('payments')]
    public function test_paying(array $have, int $copper, Coin $coin, array $left, array $handed): void
    {
        [$actualLeft, $actualHanded] = Coins::pay($have, $copper, $coin);
        $this->assertEquals($left, $actualLeft);
        $this->assertEquals($handed, $actualHanded);
        $this->assertSame(Coins::copper($have), Coins::copper($actualLeft) + Coins::copper($actualHanded));
    }

    /** @return array<string, array<int, mixed>> */
    public static function payments(): array
    {
        return [
            'the named coin' => [['gp' => 5, 'sp' => 90], 300, Coin::Gold, ['gp' => 2, 'sp' => 90], ['gp' => 3]],
            'then smaller ones' => [['gp' => 1, 'sp' => 90], 300, Coin::Gold, ['sp' => 70], ['gp' => 1, 'sp' => 20]],
            'then bigger ones that fit' => [['pp' => 3], 2000, Coin::Gold, ['pp' => 1], ['pp' => 2]],
            'a bigger one is broken' => [['pp' => 1], 300, Coin::Gold, ['gp' => 7], ['gp' => 3]],
            'the smallest one that will do' => [['pp' => 1, 'gp' => 1], 5, Coin::Copper, ['pp' => 1, 'sp' => 9, 'cp' => 5], ['cp' => 5]],
            'an astral diamond breaks into gold' => [['ad' => 1], 100, Coin::Gold, ['gp' => 9999], ['gp' => 1]],
            'a debt' => [['gp' => 1], 300, Coin::Gold, ['gp' => -2], ['gp' => 3]],
        ];
    }

    public function test_settling(): void
    {
        $this->assertEquals(['sp' => 30], Coins::settle(['gp' => -5, 'sp' => 80]));
        $this->assertEquals(['gp' => 5], Coins::settle(['gp' => -5, 'pp' => 1]));
        $this->assertEquals(['gp' => -2, 'sp' => -5], Coins::settle(['gp' => -3, 'sp' => 5]));
        $this->assertSame([], Coins::settle(['gp' => -1, 'sp' => 10]));
    }
}
