<?php
declare(strict_types=1);

namespace GamePanel;

final class GameCatalog
{
    public static function all(): array
    {
        return ['cs16' => 'Counter-Strike 1.6'];
    }

    public static function contains(string $game): bool
    {
        return array_key_exists($game, self::all());
    }

    public static function label(string $game): string
    {
        return self::all()[$game] ?? strtoupper($game);
    }
}
