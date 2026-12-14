<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $invoices = $request->user()->invoices()
            ->with(['client', 'items'])
            ->latest()
            ->get();

        return response()->json($invoices);
    }

    public function store(Request $request)
    {
        $data = $this->validateInvoice($request);
        $this->assertClientOwned($request, $data['client_id']);

        $invoice = DB::transaction(function () use ($request, $data) {
            $invoice = $request->user()->invoices()->create(
                ['number' => $this->nextNumber($request)] + $this->invoice_fields($data, 'draft')
            );
            $invoice->items()->createMany($data['items']);

            return $invoice;
        });

        return response()->json($invoice->load(['client', 'items']), 201);
    }

    public function show(Request $request, Invoice $invoice)
    {
        $this->assertOwned($request, $invoice);

        return response()->json($invoice->load(['client', 'items']));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->assertOwned($request, $invoice);
        $data = $this->validateInvoice($request);
        $this->assertClientOwned($request, $data['client_id']);

        DB::transaction(function () use ($invoice, $data) {
            $invoice->update($this->invoice_fields($data, $invoice->status));
            $invoice->items()->delete(); // a failed insert must not leave the invoice with no lines
            $invoice->items()->createMany($data['items']);
        });

        return response()->json($invoice->fresh()->load(['client', 'items']));
    }

    public function destroy(Request $request, Invoice $invoice)
    {
        $this->assertOwned($request, $invoice);
        $invoice->delete();

        return response()->json(['deleted' => true]);
    }

    public function pdf(Request $request, Invoice $invoice)
    {
        $this->assertOwned($request, $invoice);
        $invoice->load(['client', 'items']);

        $pdf = Pdf::loadView('invoice', [
            'invoice' => $invoice,
            'user' => $request->user(),
        ]);

        return $pdf->download("invoice-{$invoice->number}.pdf");
    }

    public function stats(Request $request)
    {
        $invoices = $request->user()->invoices()->with('items')->get();
        $totalInvoiced = 0;
        $paid = 0;
        $outstanding = 0;
        $overdue = 0;

        foreach ($invoices as $invoice) {
            $totalInvoiced += $invoice->total;
            if ($invoice->status === 'paid') {
                $paid += $invoice->total;
            } else {
                $outstanding += $invoice->total; // draft and sent are both still unpaid
            }
            if ($this->is_overdue($invoice)) {
                $overdue += $invoice->total;
            }
        }

        return response()->json([
            'count' => $invoices->count(),
            'total_invoiced' => round($totalInvoiced, 2),
            'paid' => round($paid, 2),
            'outstanding' => round($outstanding, 2),
            'overdue' => round($overdue, 2),
        ]);
    }

    private function is_overdue(Invoice $invoice): bool
    {
        // a draft never reached the client, so it can't be late
        return $invoice->status === 'sent' && $invoice->due_date && $invoice->due_date->lt(today());
    }

    private function validateInvoice(Request $request): array
    {
        return $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'status' => ['nullable', 'in:draft,sent,paid'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function invoice_fields(array $data, string $defaultStatus): array
    {
        return [
            'client_id' => $data['client_id'],
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'] ?? null,
            'status' => $data['status'] ?? $defaultStatus,
            'tax_rate' => $data['tax_rate'] ?? 0,
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function nextNumber(Request $request): string
    {
        $last = $request->user()->invoices()->latest('id')->first();
        $next = 1;
        if ($last) {
            $next = (int) substr($last->number, 4) + 1; // "INV-0007" -> 8, counting rows gave a number that already exists after a delete
        }

        return 'INV-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function assertOwned(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
    }

    private function assertClientOwned(Request $request, int $clientId): void
    {
        abort_unless(
            $request->user()->clients()->whereKey($clientId)->exists(),
            403,
            'That client is not yours.'
        );
    }
}
