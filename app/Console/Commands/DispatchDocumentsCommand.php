<?php

namespace App\Console\Commands;

use App\Services\Processing\DocumentDispatcher;
use Illuminate\Console\Command;

/*
| gateway:dispatch — enqueues eligible documents within the rate budget.
| Scheduled every minute. The database queue worker (queue:work, also on cron)
| then runs the RegisterDocumentJob for each.
*/
class DispatchDocumentsCommand extends Command
{
    protected $signature = 'gateway:dispatch';
    protected $description = 'Dispatch eligible queued documents to ContiSign workers (rate-limited, fair).';

    public function handle(DocumentDispatcher $dispatcher): int
    {
        $count = $dispatcher->dispatch();
        $this->info("Dispatched {$count} document(s).");
        return self::SUCCESS;
    }
}
