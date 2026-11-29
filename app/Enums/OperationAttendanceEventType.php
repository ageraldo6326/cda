<?php

namespace App\Enums;

enum OperationAttendanceEventType: string
{
    case CheckInRecorded = 'check_in_recorded';
    case CheckInReversed = 'check_in_reversed';
    case NoShowMarked = 'no_show_marked';
    case NoShowCleared = 'no_show_cleared';

    public function label(): string
    {
        return match ($this) {
            self::CheckInRecorded => 'Check-in original archivado',
            self::CheckInReversed => 'Check-in revertido por error',
            self::NoShowMarked => 'Inasistencia registrada',
            self::NoShowCleared => 'Inasistencia corregida',
        };
    }
}
