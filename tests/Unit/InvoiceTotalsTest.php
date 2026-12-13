<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use Tests\TestCase;

class InvoiceTotalsTest extends TestCase
{
    public function test_totals_round_to_cents(): void
    {
        $invoice = new Invoice(['tax_rate' => 22]);
        $invoice->setRelation('items', collect([
            new InvoiceItem(['quantity' => 3, 'unit_price' => 0.33]),
            new InvoiceItem(['quantity' => 1.5, 'unit_price' => 10]),
        ])); // no db needed, the accessors only read the items

        $this->assertEquals(15.99, $invoice->subtotal); // 0.99 + 15
        $this->assertEquals(3.52, $invoice->tax); // 3.5178 rounded
        $this->assertEquals(19.51, $invoice->total);
    }
}
