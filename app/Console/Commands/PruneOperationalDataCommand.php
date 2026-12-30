<?php

namespace App\Console\Commands;

use App\Models\AgentHeartbeat;
use App\Models\DocumentEvent;
use Illuminate\Console\Command;

/*
| gateway:prune — retention for high-volume operational tables.
| Heartbeats are short-lived; document events are kept longer. Runs daily.
*/
class PruneOperationalDataCommand extends Command
{
    protected $signature = 'gateway:prune';
    protected $description = 'Prune old heartbeats and document events per retention policy.';

    public function handle(): int
    {
        $hbDays = (int) config('gateway.retention.heartbeats_days', 7);
        $evDays = (int) config('gateway.retention.document_events_days', 180);

        $hb = AgentHeartbeat::where('received_at', '<', now()->subDays($hbDays))->delete();
        $ev = $evDays > 0
            ? DocumentEvent::where('created_at', '<', now()->subDays($evDays))->delete()
            : 0;

        $this->info("Pruned {$hb} heartbeat(s) and {$ev} document event(s).");
        return self::SUCCESS;
    }
}
