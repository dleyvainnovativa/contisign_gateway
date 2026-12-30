<?php

use App\Models\Client;
use App\Models\Document;
use App\Models\User;

it('lets a client open only its own documents', function () {
    $clientA = Client::factory()->create();
    $clientB = Client::factory()->create();

    $ownDoc = Document::factory()->for($clientA)->create();
    $otherDoc = Document::factory()->for($clientB)->create();

    $user = User::factory()->client($clientA->id)->create();

    $this->actingAs($user)->get(route('portal.documents.show', $ownDoc))->assertOk();
    $this->actingAs($user)->get(route('portal.documents.show', $otherDoc))->assertNotFound();
});

it('keeps staff out of the client portal and clients out of the admin panel', function () {
    $client = Client::factory()->create();
    $clientUser = User::factory()->client($client->id)->create();
    $staff = User::factory()->admin()->create();

    $this->actingAs($clientUser)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($staff)->get(route('portal.dashboard'))->assertForbidden();
});
