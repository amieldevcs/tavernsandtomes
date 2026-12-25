<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Coin;

/**
 * A heap of coins: ['gp' => 12, 'sp' => 5]. All functions take and give such an array; a coin that
 * isn't in it is 0.
 *
 * One rule of our table: coins never turn into bigger ones by themselves. 100 silver stays 100
 * silver until somebody goes to a money changer (Purse::exchange). Breaking a bigger coin to pay
 * for something small is fine, any shopkeeper gives change.
 */
class Coins
{
    /** @param array<string, int> $coins */
    public static function copper(array $coins): int
    {
        $total = 0;
        foreach (Coin::cases() as $coin) {
            $total += ($coins[$coin->value] ?? 0) * $coin->copper();
        }

        return $total;
    }

    /**
     * An amount in coins, starting with the coin somebody named and going down: 2.5 pp is 2 pp and
     * 5 gp. Never electrum or platinum unless it was named; nobody hands those out as change.
     *
     * @return array<string, int>
     */
    public static function split(int $copper, Coin $top = Coin::Gold): array
    {
        $sign = $copper < 0 ? -1 : 1;
        $rest = abs($copper);
        $coins = [];
        foreach ([$top, Coin::Gold, Coin::Silver, Coin::Copper] as $coin) {
            if ($coin->copper() <= $top->copper() && ($count = intdiv($rest, $coin->copper())) > 0) {
                $coins[$coin->value] = $sign * $count;
                $rest -= $count * $coin->copper();
            }
        }

        return $coins;
    }

    /**
     * @param  array<string, int>  $a
     * @param  array<string, int>  $b
     * @return array<string, int>
     */
    public static function add(array $a, array $b, int $sign = 1): array
    {
        foreach ($b as $coin => $count) {
            $a[$coin] = ($a[$coin] ?? 0) + $sign * $count;
        }

        return array_filter($a);
    }

    /**
     * Pays an amount. First with the coin that was named, then with smaller ones, then with bigger
     * ones that fit; when that isn't exact, the smallest coin left is broken for change.
     *
     * With too little money the rest becomes a debt in the named coin. Whether that's allowed is up
     * to the caller (Purse::mustCover).
     *
     * @param  array<string, int>  $have
     * @return array{0: array<string, int>, 1: array<string, int>} [what's left, what was handed over]
     */
    public static function pay(array $have, int $copper, Coin $named = Coin::Gold): array
    {
        $order = collect(Coin::cases()); // biggest first
        $smaller = $order->filter(fn (Coin $c) => $c->copper() < $named->copper());
        $bigger = $order->filter(fn (Coin $c) => $c->copper() > $named->copper())->reverse();

        $handed = [];
        foreach ([$named, ...$smaller, ...$bigger] as $coin) {
            $count = min(max($have[$coin->value] ?? 0, 0), intdiv($copper, $coin->copper()));
            if ($count > 0) {
                $have[$coin->value] -= $count;
                $handed[$coin->value] = $count;
                $copper -= $count * $coin->copper();
            }
        }
        if ($copper === 0) {
            return [array_filter($have), $handed];
        }

        // Every coin still here is worth more than what's left to pay.
        $broken = $order->reverse()->first(fn (Coin $c) => ($have[$c->value] ?? 0) > 0);
        if ($broken) {
            $have[$broken->value]--;
            $have = self::add($have, self::split($broken->copper() - $copper, self::below($broken)));

            return [array_filter($have), self::add($handed, self::split($copper, $named->copper() < $broken->copper() ? $named : self::below($broken)))];
        }
        $debt = self::split($copper, $named);

        return [self::add($have, $debt, -1), self::add($handed, $debt)];
    }

    /**
     * Taking back an old entry can leave one coin below zero while there's plenty of another: the
     * 5 gp are gone, but 80 sp are still here. The others then pay for it. When there's less than
     * nothing in all, it's one debt.
     *
     * @param  array<string, int>  $coins
     * @return array<string, int>
     */
    public static function settle(array $coins): array
    {
        $total = self::copper($coins);
        if ($total < 0) {
            return self::split($total);
        }
        $debts = array_filter($coins, fn (int $count) => $count < 0);
        $coins = array_filter($coins, fn (int $count) => $count > 0);
        foreach ($debts as $key => $count) {
            [$coins] = self::pay($coins, -$count * Coin::from($key)->copper(), Coin::from($key));
        }

        return $coins;
    }

    /**
     * For the API: every coin, also the ones there are none of.
     *
     * @param  array<string, int>  $coins
     * @return array<string, int>
     */
    public static function all(array $coins): array
    {
        return array_merge(array_fill_keys(array_column(Coin::cases(), 'value'), 0), $coins);
    }

    // The biggest coin to give change in: one step down, but never electrum.
    private static function below(Coin $coin): Coin
    {
        return match ($coin) {
            Coin::Astral, Coin::Platinum => Coin::Gold,
            Coin::Gold, Coin::Electrum => Coin::Silver,
            default => Coin::Copper,
        };
    }
}
