<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Services\Documents\DocumentStateMachine;
use Illuminate\Console\Command;

/*
| gateway:recover — crash recovery.
| Documents left in uploading / awaiting_confirmation past a timeout belong to
| a worker that died mid-flight. We CANNOT know whether ContiSign already
| registered them, so they go to requires_review (never a blind retry), exactly
| as the ambiguous-outcome policy demands. Pending work itself always survives
| in MySQL, so there is nothing else to rebuild.
*/
class RecoverStuckDocumentsCommand extends Command
{
    protected $signature = 'gateway:recover {--minutes=15 : Age after which an in-flight document is considered stuck}';
    protected $description = 'Route documents stuck in-flight (crashed worker) to requires_review.';

    public function handle(DocumentStateMachine $stateMachine): int
    {
        $cutoff = now()->subMinutes((int) $this->option('minutes'));

        $stuck = Document::whereIn('status', [
            DocumentStatus::Uploading->value,
            DocumentStatus::AwaitingConfirmation->value,
        ])->where('updated_at', '<=', $cutoff)->get();

        foreach ($stuck as $document) {
            $stateMachine->transition(
                $document,
                DocumentStatus::RequiresReview,
                'Recuperación: trabajador interrumpido; resultado desconocido',
                actor: 'scheduler:recover',
                attributes: ['last_error_code' => 'WORKER_STUCK'],
            );
        }

        $this->info("Recovered {$stuck->count()} stuck document(s) to requires_review.");
        return self::SUCCESS;
    }
}
