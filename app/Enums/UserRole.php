<?php

namespace App\Enums;

enum UserRole: string
{
    case Superadmin = 'superadmin';
    case Operator = 'operator';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadministrador',
            self::Operator => 'Operador',
            self::Member => 'Miembro',
        };
    }

    /**
     * @return list<string>
     */
    public static function internalValues(): array
    {
        return [self::Superadmin->value, self::Operator->value];
    }
}
