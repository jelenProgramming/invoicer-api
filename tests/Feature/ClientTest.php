<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_and_list_clients(): void
    {
        $user = User::factory()->create();

        $create = $this->actingAs($user)->postJson('/api/clients', [
            'name' => 'Acme d.o.o.',
            'email' => 'billing@acme.test',
            'address' => 'Glavni trg 1, Maribor',
        ]);
        $create->assertStatus(201);

        $list = $this->actingAs($user)->getJson('/api/clients');
        $list->assertOk();
        $list->assertJsonCount(1);
        $list->assertJsonPath('0.name', 'Acme d.o.o.');
        $list->assertJsonPath('0.invoices_count', 0);
    }

    public function test_client_needs_a_name(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/clients', ['email' => 'x@acme.test']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('name');
    }

    public function test_update_client(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Old name']);

        $response = $this->actingAs($user)->putJson('/api/clients/'.$client->id, ['name' => 'New name']);

        $response->assertOk();
        $this->assertSame('New name', $client->fresh()->name);
    }

    public function test_delete_client(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);

        $this->actingAs($user)->deleteJson('/api/clients/'.$client->id)->assertOk();

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }
}
