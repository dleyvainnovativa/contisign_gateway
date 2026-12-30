<?php

use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientSetting;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('documents');
    $this->client = Client::factory()->create();
    ClientSetting::factory()->for($this->client)->create();
    $this->agent = Agent::factory()->for($this->client)->create();
    Sanctum::actingAs($this->agent, ['agent']);
});

function pdf(string $name = 'EXP-123.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>\n%%EOF");
}

it('receives a valid document and queues it', function () {
    $uuid = (string) Str::uuid();

    $this->post('/api/v1/documents', [
        'uuid' => $uuid, 'original_filename' => 'EXP-123.pdf', 'extension' => 'pdf', 'file' => pdf(),
    ])->assertCreated()->assertJson(['uuid' => $uuid, 'status' => 'queued', 'duplicate' => false]);

    expect(Document::where('uuid', $uuid)->value('status'))->toBe('queued');
});

it('is idempotent on the document uuid', function () {
    $uuid = (string) Str::uuid();
    $payload = fn () => ['uuid' => $uuid, 'original_filename' => 'EXP-123.pdf', 'extension' => 'pdf', 'file' => pdf()];

    $this->post('/api/v1/documents', $payload())->assertCreated();
    $this->post('/api/v1/documents', $payload())->assertOk()->assertJson(['duplicate' => true]);

    expect(Document::where('uuid', $uuid)->count())->toBe(1);
});

it('rejects a file that is not really a PDF', function () {
    $bad = UploadedFile::fake()->createWithContent('bad.pdf', 'this is not a pdf');

    $this->post('/api/v1/documents', [
        'uuid' => (string) Str::uuid(), 'original_filename' => 'bad.pdf', 'extension' => 'pdf', 'file' => $bad,
    ])->assertCreated()->assertJson(['status' => 'failed']);
});

it('refuses uploads from a disabled agent', function () {
    $agent = Agent::factory()->for($this->client)->disabled()->create();
    Sanctum::actingAs($agent, ['agent']);

    $this->post('/api/v1/documents', [
        'uuid' => (string) Str::uuid(), 'file' => pdf(),
    ])->assertForbidden();
});
