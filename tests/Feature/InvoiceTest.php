<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function invoiceData(int $clientId): array
    {
        return [
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'status' => 'sent',
            'tax_rate' => 22,
            'items' => [
                ['description' => 'Website', 'quantity' => 2, 'unit_price' => 100],
                ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 50],
            ],
        ];
    }

    public function test_create_invoice_with_items_and_totals(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);

        $response = $this->actingAs($user)->postJson('/api/invoices', $this->invoiceData($client->id));

        $response->assertStatus(201);
        $response->assertJsonPath('number', 'INV-0001');
        $response->assertJsonCount(2, 'items');
        $this->assertEquals(250, $response->json('subtotal')); // 2*100 + 1*50
        $this->assertEquals(55, $response->json('tax')); // 22% of 250
        $this->assertEquals(305, $response->json('total'));
    }

    public function test_invoice_needs_at_least_one_item(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);
        $data = $this->invoiceData($client->id);
        $data['items'] = [];

        $response = $this->actingAs($user)->postJson('/api/invoices', $data);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('items');
    }

    public function test_numbers_go_up_and_dont_repeat_after_delete(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);

        $first = $this->actingAs($user)->postJson('/api/invoices', $this->invoiceData($client->id));
        $second = $this->actingAs($user)->postJson('/api/invoices', $this->invoiceData($client->id));
        $this->assertSame('INV-0002', $second->json('number'));

        $this->actingAs($user)->deleteJson('/api/invoices/'.$first->json('id'))->assertOk();
        $third = $this->actingAs($user)->postJson('/api/invoices', $this->invoiceData($client->id));

        $this->assertSame('INV-0003', $third->json('number'));
    }

    public function test_show_update_and_delete_invoice(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);
        $id = $this->actingAs($user)->postJson('/api/invoices', $this->invoiceData($client->id))->json('id');

        $this->actingAs($user)->getJson('/api/invoices/'.$id)->assertOk()->assertJsonPath('client.name', 'Acme');

        $data = $this->invoiceData($client->id);
        $data['status'] = 'paid';
        $data['tax_rate'] = 0;
        $data['items'] = [['description' => 'Only this', 'quantity' => 3, 'unit_price' => 10]];
        $update = $this->actingAs($user)->putJson('/api/invoices/'.$id, $data);
        $update->assertOk();
        $update->assertJsonPath('status', 'paid');
        $update->assertJsonCount(1, 'items'); // old lines were replaced, not added to
        $this->assertEquals(30, $update->json('total'));

        $this->actingAs($user)->deleteJson('/api/invoices/'.$id)->assertOk();
        $this->assertDatabaseMissing('invoices', ['id' => $id]);
        $this->assertDatabaseMissing('invoice_items', ['invoice_id' => $id]);
    }

    public function test_stats(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);
        $data = $this->invoiceData($client->id); // 305 each
        $this->actingAs($user)->postJson('/api/invoices', $data);
        $data['status'] = 'paid';
        $this->actingAs($user)->postJson('/api/invoices', $data);

        $response = $this->actingAs($user)->getJson('/api/stats');

        $response->assertOk();
        $response->assertJsonPath('count', 2);
        $this->assertEquals(610, $response->json('total_invoiced'));
        $this->assertEquals(305, $response->json('paid'));
        $this->assertEquals(305, $response->json('outstanding'));
    }

    public function test_pdf_download(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);
        $id = $this->actingAs($user)->postJson('/api/invoices', $this->invoiceData($client->id))->json('id');

        $response = $this->actingAs($user)->get('/api/invoices/'.$id.'/pdf');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
