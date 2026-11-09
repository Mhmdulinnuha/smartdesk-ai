<?php

namespace App\Enums;

enum TicketPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Rendah (Low)',
            self::Medium => 'Sedang (Medium)',
            self::High => 'Tinggi (High)',
            self::Critical => 'Kritis (Critical)',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Low => 'bg-slate-100 text-slate-700 ring-slate-300 dark:bg-slate-800 dark:text-slate-300',
            self::Medium => 'bg-blue-50 text-blue-700 ring-blue-300 dark:bg-blue-950 dark:text-blue-300',
            self::High => 'bg-amber-50 text-amber-700 ring-amber-300 dark:bg-amber-950 dark:text-amber-300',
            self::Critical => 'bg-rose-50 text-rose-700 ring-rose-300 dark:bg-rose-950 dark:text-rose-300',
        };
    }
}
