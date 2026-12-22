<?php

namespace App\Enums;

trait HasOptions
{
    /** @return array<string,string> nilai => label */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn ($c) => $c->label(), self::cases()));
    }
}
