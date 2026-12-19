<?php

namespace App\Http\Controllers;

use App\Models\GrepTrainProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The game's export-file JSON, one per account; the newer exportedAt wins. */
class GrepTrainProgressController extends Controller
{
    private const MAX_BYTES = 200_000;

    private function json(string $text, int $status = 200)
    {
        return response($text, $status, ['Content-Type' => 'application/json']);
    }

    public function show(Request $request)
    {
        $progress = GrepTrainProgress::where('user_id', $request->user()->id)->first();

        return $progress ? $this->json($progress->data) : response()->noContent();
    }

    public function update(Request $request)
    {
        abort_if(strlen($request->getContent()) > self::MAX_BYTES, 413);
        $request->validate([
            'app' => ['required', 'in:grep-master'],
            'format' => ['required', 'integer', 'min:1'],
            'exportedAt' => ['required', 'date'],
            'learner' => ['required', 'array'],
        ]);
        // Stored as the exact text sent; the game cleans every field again on
        // load (progress-io.js).
        $exportedAt = Carbon::parse($request->input('exportedAt'));

        $stored = GrepTrainProgress::firstOrNew(['user_id' => $request->user()->id]);
        if ($stored->exists && $stored->exported_at->gt($exportedAt)) {
            return $this->json($stored->data, 409); // another device saved later
        }
        $stored->fill(['data' => $request->getContent(), 'exported_at' => $exportedAt])->save();

        return response()->noContent();
    }
}
