<?php

namespace App\Photo;

enum Visibility: string
{
    case Public = 'public';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Publique',
            self::Private => 'Privée',
        };
    }
}
