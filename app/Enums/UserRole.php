<?php

namespace App\Enums;

/*
|--------------------------------------------------------------------------
| UserRole — role-based authorization
|--------------------------------------------------------------------------
| admin    → full access to the administration panel and global controls.
| operator → monitor + per-client operations, no global config/kill switches.
| client   → the client portal only, scoped to their own client_id.
*/
enum UserRole: string
{
    case Admin    = 'admin';
    case Operator = 'operator';
    case Client   = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Admin    => 'Administrador',
            self::Operator => 'Operador',
            self::Client   => 'Cliente',
        };
    }

    public function isStaff(): bool
    {
        return $this === self::Admin || $this === self::Operator;
    }
}
