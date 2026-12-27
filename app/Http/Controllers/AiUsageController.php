<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AiUsage;
use Illuminate\Http\Request;

class AiUsageController extends Controller
{
    /** Called by the web server before it asks Gemini. */
    public function reserve(Request $request)
    {
        $input = $this->visitor($request);

        return $this->reply(AiUsage::reserve($this->account(), $input['visitor'], $input['address']));
    }

    public function finish(Request $request, int $id)
    {
        $input = $request->validate([
            'outcome' => 'required|in:answered,refused,failed',
            'detail' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,40}$/D'],
            'calls' => 'required|integer|between:0,9',
            'tokens_in' => 'required|integer|between:0,1000000',
            'tokens_out' => 'required|integer|between:0,1000000',
        ]);

        return $this->reply(['saved' => AiUsage::finish($id, $input['outcome'], $input['detail'] ?? null,
            (int) $input['calls'], (int) $input['tokens_in'], (int) $input['tokens_out'])]);
    }

    public function canned(Request $request)
    {
        $input = $this->visitor($request);
        $detail = $request->validate(['detail' => ['required', 'string', 'regex:/^[a-z0-9_]{1,40}$/D']])['detail'];
        AiUsage::canned($this->account(), $input['visitor'], $detail);

        return $this->reply(['saved' => true]);
    }

    public function summary(Request $request)
    {
        $days = (int) ($request->validate(['days' => 'nullable|integer|between:1,90'])['days'] ?? 30);

        return $this->reply(AiUsage::summary($days));
    }

    private function visitor(Request $request): array
    {
        return $request->validate([
            'visitor' => ['required', 'string', 'regex:/^[a-f0-9-]{36}$/D'],
            'address' => 'required|string|max:64',
        ]);
    }

    /** A guest is allowed here, so read the account without requiring one. A locked account counts as a guest. */
    private function account(): ?User
    {
        $user = auth('sanctum')->user();

        return $user instanceof User && $user->status === 'active' ? $user : null;
    }

    private function reply(array $data)
    {
        return response()->json(['success' => true, 'data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
