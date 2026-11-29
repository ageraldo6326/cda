<?php

namespace App\Enums;

enum OperationRequirementSource: string
{
    case Internal = 'internal';
    case External = 'external';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Interno',
            self::External => 'Externo',
        };
    }
}
