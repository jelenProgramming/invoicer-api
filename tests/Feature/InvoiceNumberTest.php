<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_number_does_not_repeat_after_a_delete(): void
    {
        $user = User::factory()->create();
        $client = $user->clients()->create(['name' => 'Acme']);
        $data = [
            'client_id' => $client->id,
            'issue_date' => '2026-12-01',
            'items' => [['description' => 'Website', 'quantity' => 1, 'unit_price' => 100]],
        ];

        $first = $this->actingAs($user)->postJson('/api/invoices', $data);
        $second = $this->actingAs($user)->postJson('/api/invoices', $data);
        $this->assertSame('INV-0001', $first->json('number'));
        $this->assertSame('INV-0002', $second->json('number'));

        $this->actingAs($user)->deleteJson('/api/invoices/'.$first->json('id'))->assertOk();
        $third = $this->actingAs($user)->postJson('/api/invoices', $data);

        $this->assertSame('INV-0003', $third->json('number')); // used to be INV-0002 again
    }
}
