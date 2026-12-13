<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $clients = $request->user()->clients()->withCount('invoices')->latest()->get(); // invoices_count is shown in the client list

        return response()->json($clients);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
        ]);

        $client = $request->user()->clients()->create($data); // creating through the relation fills user_id for me

        return response()->json($client, 201);
    }

    public function update(Request $request, Client $client)
    {
        $this->checkClientIsMine($request, $client);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
        ]);

        $client->update($data);

        return response()->json($client);
    }

    public function destroy(Request $request, Client $client)
    {
        $this->checkClientIsMine($request, $client);
        $client->delete(); // their invoices go too (cascadeOnDelete), the frontend warns about that

        return response()->json(['deleted' => true]);
    }

    private function checkClientIsMine(Request $request, Client $client): void
    {
        abort_unless($client->user_id === $request->user()->id, 403); // 403 and not 404, the client exists, it's just not yours
    }
}
