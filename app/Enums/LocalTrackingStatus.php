<?php

namespace App\Enums;

/*
|--------------------------------------------------------------------------
| LocalTrackingStatus — Windows agent's local (SQLite) tracking state
|--------------------------------------------------------------------------
| Mirrors the C# agent's local state machine. Defined here too so the server
| can interpret agent-reported states consistently. The agent owns these;
| the server owns DocumentStatus.
*/
enum LocalTrackingStatus: string
{
    case Detected      = 'detected';       // file seen, confirmed complete
    case Submitting    = 'submitting';     // uploading to the Gateway API
    case Submitted     = 'submitted';      // Gateway acknowledged reception
    case AwaitingResult = 'awaiting_result'; // polling for ContiSign outcome
    case Archived      = 'archived';       // moved to successful/error folder
    case ArchiveFailed = 'archive_failed'; // move failed, needs recovery

    public function label(): string
    {
        return match ($this) {
            self::Detected       => 'Detectado',
            self::Submitting     => 'Enviando',
            self::Submitted      => 'Enviado',
            self::AwaitingResult => 'Esperando resultado',
            self::Archived       => 'Archivado',
            self::ArchiveFailed  => 'Error al archivar',
        };
    }
}
