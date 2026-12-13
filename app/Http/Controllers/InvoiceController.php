<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    // region crud
    public function index(Request $request)
    {
        $invoices = $request->user()->invoices()->with(['client', 'items'])->latest()->get(); // only my invoices, never everyone's

        return response()->json($invoices);
    }

    public function store(Request $request)
    {
        $data = $this->validateInvoice($request);
        $this->checkClientIsMine($request, $data['client_id']);

        $invoice = $request->user()->invoices()->create([
            'client_id' => $data['client_id'],
            'number' => $this->nextNumber($request),
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'tax_rate' => $data['tax_rate'] ?? 0,
            'notes' => $data['notes'] ?? null,
        ]);
        $invoice->items()->createMany($data['items']); // invoice and its lines come in one request

        return response()->json($invoice->load(['client', 'items']), 201);
    }

    public function show(Request $request, Invoice $invoice)
    {
        $this->checkInvoiceIsMine($request, $invoice);

        return response()->json($invoice->load(['client', 'items']));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->checkInvoiceIsMine($request, $invoice);
        $data = $this->validateInvoice($request);
        $this->checkClientIsMine($request, $data['client_id']);

        $invoice->update([
            'client_id' => $data['client_id'],
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'] ?? null,
            'status' => $data['status'] ?? $invoice->status,
            'tax_rate' => $data['tax_rate'] ?? 0,
            'notes' => $data['notes'] ?? null,
        ]);
        $invoice->items()->delete(); // simpler than matching old lines to new ones, I just replace them all
        $invoice->items()->createMany($data['items']);

        return response()->json($invoice->fresh()->load(['client', 'items']));
    }

    public function destroy(Request $request, Invoice $invoice)
    {
        $this->checkInvoiceIsMine($request, $invoice);
        $invoice->delete(); // items go with it (cascadeOnDelete in the migration)

        return response()->json(['deleted' => true]);
    }
    // endregion

    // region pdf and stats
    public function pdf(Request $request, Invoice $invoice)
    {
        $this->checkInvoiceIsMine($request, $invoice);
        $invoice->load(['client', 'items']);

        $pdf = Pdf::loadView('invoice', ['invoice' => $invoice, 'user' => $request->user()]); // resources/views/invoice.blade.php

        return $pdf->download('invoice-'.$invoice->number.'.pdf');
    }

    public function stats(Request $request)
    {
        $invoices = $request->user()->invoices()->with('items')->get();
        $totalInvoiced = 0;
        $paid = 0;
        $outstanding = 0;

        foreach ($invoices as $invoice) {
            $totalInvoiced += $invoice->total;
            if ($invoice->status === 'paid') {
                $paid += $invoice->total;
            } else {
                $outstanding += $invoice->total; // draft and sent both count as not paid yet
            }
        }

        return response()->json([
            'count' => $invoices->count(),
            'total_invoiced' => round($totalInvoiced, 2),
            'paid' => round($paid, 2),
            'outstanding' => round($outstanding, 2),
        ]);
    }
    // endregion

    // region helpers
    private function validateInvoice(Request $request): array
    {
        return $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:draft,sent,paid'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'], // an invoice without lines makes no sense
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function nextNumber(Request $request): string
    {
        $last = $request->user()->invoices()->latest('id')->first();
        $next = 1;
        if ($last) {
            $next = (int) substr($last->number, 4) + 1; // "INV-0007" -> 7, counting rows would repeat a number after a delete
        }

        return 'INV-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function checkInvoiceIsMine(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 403); // route model binding finds ANY invoice by id, so I check the owner here
    }

    private function checkClientIsMine(Request $request, int $clientId): void
    {
        $isMine = $request->user()->clients()->whereKey($clientId)->exists(); // exists:clients,id only checks the id is real, not whose it is
        abort_unless($isMine, 403, 'That client is not yours.');
    }
    // endregion
}
