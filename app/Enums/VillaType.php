<?php

namespace App\Enums;

enum VillaType: string
{
    case Villa = 'villa';
    case Room = 'room';

    public function label(): string
    {
        return match ($this) {
            self::Villa => 'Villa',
            self::Room => 'Habitación',
        };
    }
}
