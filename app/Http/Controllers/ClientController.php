<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(
            $request->user()->clients()->withCount('invoices')->latest()->get()
        );
    }

    public function store(Request $request)
    {
        $client = $request->user()->clients()->create($this->validate_client($request));

        return response()->json($client, 201);
    }

    public function update(Request $request, Client $client)
    {
        $this->authorizeOwner($request, $client);
        $client->update($this->validate_client($request));

        return response()->json($client);
    }

    public function destroy(Request $request, Client $client)
    {
        $this->authorizeOwner($request, $client);
        $client->delete();

        return response()->json(['deleted' => true]);
    }

    private function validate_client(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
        ]);
    }

    private function authorizeOwner(Request $request, Client $client): void
    {
        abort_unless($client->user_id === $request->user()->id, 403);
    }
}
