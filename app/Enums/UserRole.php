<?php

namespace App\Enums;

enum UserRole: string
{
    case Employee = 'employee';
    case Technician = 'technician';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Karyawan',
            self::Technician => 'Teknisi',
            self::Admin => 'Administrator',
        };
    }
}
