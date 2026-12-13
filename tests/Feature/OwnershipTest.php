<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_only_show_my_own_data(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->clients()->create(['name' => 'My client']);
        $otherClient = $other->clients()->create(['name' => 'Their client']);
        $other->invoices()->create(['client_id' => $otherClient->id, 'number' => 'INV-0001', 'issue_date' => '2026-12-01']);

        $this->actingAs($me)->getJson('/api/clients')->assertJsonCount(1)->assertJsonPath('0.name', 'My client');
        $this->actingAs($me)->getJson('/api/invoices')->assertJsonCount(0);
        $this->actingAs($me)->getJson('/api/stats')->assertJsonPath('count', 0);
    }

    public function test_cant_touch_someone_elses_client(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirClient = $other->clients()->create(['name' => 'Their client']);

        $this->actingAs($me)->putJson('/api/clients/'.$theirClient->id, ['name' => 'hacked'])->assertStatus(403);
        $this->actingAs($me)->deleteJson('/api/clients/'.$theirClient->id)->assertStatus(403);

        $this->assertSame('Their client', $theirClient->fresh()->name);
    }

    public function test_cant_touch_someone_elses_invoice(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirClient = $other->clients()->create(['name' => 'Their client']);
        $theirInvoice = $other->invoices()->create(['client_id' => $theirClient->id, 'number' => 'INV-0001', 'issue_date' => '2026-12-01']);
        $myClient = $me->clients()->create(['name' => 'My client']);
        $data = [
            'client_id' => $myClient->id,
            'issue_date' => '2026-12-01',
            'items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 1]],
        ];

        $this->actingAs($me)->getJson('/api/invoices/'.$theirInvoice->id)->assertStatus(403);
        $this->actingAs($me)->putJson('/api/invoices/'.$theirInvoice->id, $data)->assertStatus(403);
        $this->actingAs($me)->get('/api/invoices/'.$theirInvoice->id.'/pdf')->assertStatus(403);
        $this->actingAs($me)->deleteJson('/api/invoices/'.$theirInvoice->id)->assertStatus(403);

        $this->assertDatabaseHas('invoices', ['id' => $theirInvoice->id]);
    }

    public function test_cant_bill_someone_elses_client(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirClient = $other->clients()->create(['name' => 'Their client']);

        $response = $this->actingAs($me)->postJson('/api/invoices', [
            'client_id' => $theirClient->id, // the id exists, it just isn't mine
            'issue_date' => '2026-12-01',
            'items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 1]],
        ]);

        $response->assertStatus(403);
        $this->assertSame(0, $me->invoices()->count());
    }
}
