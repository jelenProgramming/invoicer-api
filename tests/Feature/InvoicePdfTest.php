<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_downloads_as_pdf(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);
        $invoice = $this->actingAs($user)->postJson('/api/invoices', [
            'client_id' => $client->id,
            'issue_date' => '2026-12-01',
            'items' => [['description' => 'Website', 'quantity' => 1, 'unit_price' => 100]],
        ]);

        $response = $this->actingAs($user)->get('/api/invoices/'.$invoice->json('id').'/pdf');

        $response->assertOk(); // was a 500 on a fresh clone, blade had no storage/framework/views to compile into
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
