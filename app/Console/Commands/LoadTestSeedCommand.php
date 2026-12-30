<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Models\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| gateway:loadtest:seed — quickly create N queued documents for a client so the
| processing engine can be load-tested against the mock ContiSign driver.
| NOT for production: it inserts queued rows without real files, so run it with
| CONTISIGN_DRIVER=mock (the mock doesn't read the file).
*/
class LoadTestSeedCommand extends Command
{
    protected $signature = 'gateway:loadtest:seed {count=10000} {--client=}';
    protected $description = 'Seed N queued documents for load-testing the processing engine (mock driver).';

    public function handle(): int
    {
        if (config('contisign.driver') !== 'mock') {
            $this->error('Refusing to run: set CONTISIGN_DRIVER=mock for load tests.');
            return self::FAILURE;
        }

        $client = $this->option('client')
            ? Client::findOrFail($this->option('client'))
            : Client::firstOrFail();

        $count = (int) $this->argument('count');
        $now = now();
        $bar = $this->output->createProgressBar($count);

        foreach (array_chunk(range(1, $count), 1000) as $chunk) {
            $rows = array_map(function () use ($client, $now) {
                $uuid = (string) Str::uuid();
                return [
                    'uuid'              => $uuid,
                    'client_id'         => $client->id,
                    'original_filename' => 'LOAD-' . substr($uuid, 0, 8) . '.pdf',
                    'storage_path'      => 'loadtest/' . $uuid . '.pdf',
                    'mime_type'         => 'application/pdf',
                    'file_size'         => random_int(1000, 500000),
                    'sha256'            => hash('sha256', $uuid),
                    'page_count'        => random_int(1, 20),
                    'status'            => DocumentStatus::Queued->value,
                    'received_at'       => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }, $chunk);

            DB::table('documents')->insert($rows);
            $bar->advance(count($chunk));
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Seeded {$count} queued documents for client {$client->name} (#{$client->id}).");
        $this->line('Now run: php artisan gateway:dispatch && php artisan queue:work');
        return self::SUCCESS;
    }
}
