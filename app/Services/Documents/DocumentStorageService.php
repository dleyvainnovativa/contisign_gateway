<?php

namespace App\Services\Documents;

use App\Models\Client;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| DocumentStorageService — private, sharded filesystem storage
|--------------------------------------------------------------------------
| PDFs are stored on the 'documents' disk (never MySQL), sharded so no single
| directory holds more than a few thousand files at 256k+ scale:
|
|   client/{client_id}/{Y}/{m}/{d}/{uuid-prefix}/{uuid}.pdf
*/
class DocumentStorageService
{
    private string $disk;

    public function __construct()
    {
        $this->disk = (string) config('gateway.storage.disk', 'documents');
    }

    /** Build the relative storage path for a document. */
    public function relativePath(Client $client, string $uuid, string $ext = 'pdf'): string
    {
        $prefixLen = (int) config('gateway.storage.shard_prefix_len', 2);
        $prefix = substr(str_replace('-', '', $uuid), 0, max(1, $prefixLen));
        $date = now();

        return sprintf(
            'client/%d/%s/%s/%s/%s/%s.%s',
            $client->id,
            $date->format('Y'),
            $date->format('m'),
            $date->format('d'),
            $prefix,
            $uuid,
            strtolower($ext),
        );
    }

    /** Store an uploaded file at its sharded path; returns the relative path. */
    public function store(UploadedFile $file, Client $client, string $uuid, string $ext = 'pdf'): string
    {
        $path = $this->relativePath($client, $uuid, $ext);
        $dir  = dirname($path);

        Storage::disk($this->disk)->putFileAs($dir, $file, basename($path));

        return $path;
    }

    public function absolutePath(string $relativePath): string
    {
        return Storage::disk($this->disk)->path($relativePath);
    }

    public function exists(string $relativePath): bool
    {
        return Storage::disk($this->disk)->exists($relativePath);
    }

    /** SHA-256 of a file on disk (used for integrity + dedup). */
    public function hash(string $absolutePath): string
    {
        return hash_file('sha256', $absolutePath);
    }

    /** Free bytes on the documents disk root. */
    public function freeBytes(): ?float
    {
        $root = config("filesystems.disks.{$this->disk}.root") ?? storage_path('app/' . $this->disk);
        $free = @disk_free_space($root);
        return $free === false ? null : $free;
    }

    /** True while free space is above the configured floor (storage backpressure). */
    public function hasCapacity(): bool
    {
        $free = $this->freeBytes();
        if ($free === null) {
            return true; // can't tell → don't block reception on this alone
        }
        $minFree = (int) config('gateway.storage.min_free_gb', 20) * 1024 ** 3;
        return $free > $minFree;
    }
}
