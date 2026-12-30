<?php

namespace App\Enums;

/*
|--------------------------------------------------------------------------
| AgentStatus — connectivity / operational state of a Windows agent
|--------------------------------------------------------------------------
| Derived server-side from heartbeats (online/offline) and operator action
| (paused/disabled). "offline" is inferred when the last heartbeat is older
| than the agent's heartbeat interval times a tolerance factor.
*/
enum AgentStatus: string
{
    case Provisioning = 'provisioning'; // enrolled, no heartbeat yet
    case Online       = 'online';       // heartbeat within tolerance
    case Paused       = 'paused';       // temporarily told to stop submitting
    case Offline      = 'offline';      // no recent heartbeat
    case Disabled     = 'disabled';     // credentials revoked / turned off

    public function label(): string
    {
        return match ($this) {
            self::Provisioning => 'Aprovisionando',
            self::Online       => 'En línea',
            self::Paused       => 'Pausado',
            self::Offline      => 'Sin conexión',
            self::Disabled     => 'Deshabilitado',
        };
    }

    /** Whether the agent is allowed to submit documents right now. */
    public function canSubmit(): bool
    {
        return $this === self::Online;
    }

    /** CSS pill modifier for the panels. */
    public function pillClass(): string
    {
        return match ($this) {
            self::Online       => 'green',
            self::Paused       => 'amber',
            self::Provisioning => 'blue',
            self::Offline, self::Disabled => 'red',
        };
    }
}
