<?php

namespace App\Support;

class EcommercePrintSlots
{
    public const POSITIONS = ['front' => 'Fronte', 'back' => 'Retro', 'sleeve_left' => 'Manica sinistra', 'sleeve_right' => 'Manica destra'];
    public const PER_POSITION = 4;
    public const PATTERN = '(?:front|back|sleeve_left|sleeve_right)(?:_[2-4])?';

    public static function keys(): array
    {
        $keys = [];
        foreach (array_keys(self::POSITIONS) as $side) {
            for ($i = 1; $i <= self::PER_POSITION; $i++) $keys[] = $side.($i === 1 ? '' : '_'.$i);
        }
        return $keys;
    }

    public static function side(string $slot): string
    {
        return preg_replace('/_[2-4]$/', '', $slot);
    }

    public static function label(string $slot): string
    {
        $side = self::side($slot);
        return (self::POSITIONS[$side] ?? $slot).($side === $slot ? '' : ' · stampa '.substr($slot, -1));
    }

    public static function ordered(array $values): array
    {
        return array_intersect_key(array_replace(array_fill_keys(self::keys(), null), $values), $values);
    }
}
