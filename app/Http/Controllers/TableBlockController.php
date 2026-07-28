<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\Table;
use App\Models\TableBlock;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TableBlockController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $query = TableBlock::query()->orderBy('start_time');

        if ($request->filled('table_id')) {
            $query->where('table_id', $request->integer('table_id'));
        }

        return $this->success($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'table_id' => ['required', 'exists:tables,id'],
            'start_time' => ['required', 'date'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $table = Table::query()->findOrFail($validated['table_id']);
        $start = Carbon::parse($validated['start_time']);
        $end = Carbon::parse($validated['end_time']);

        if (TableBlock::overlapsTable($table->id, $start, $end)) {
            return response()->json([
                'success' => false,
                'message' => 'Der Zeitraum überschneidet sich mit einer bestehenden Sperrung',
            ], 422);
        }

        $block = TableBlock::query()->create([
            'table_id' => $table->id,
            'start_time' => $start,
            'end_time' => $end,
            'reason' => $validated['reason'] ?? null,
        ]);

        return $this->created($block);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $block = TableBlock::query()->find($id);

        if (! $block) {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), [
            'start_time' => ['sometimes', 'date'],
            'end_time' => ['sometimes', 'date', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $start = isset($validated['start_time'])
            ? Carbon::parse($validated['start_time'])
            : $block->start_time->copy();
        $end = isset($validated['end_time'])
            ? Carbon::parse($validated['end_time'])
            : $block->end_time->copy();

        if ($end->lte($start)) {
            return response()->json([
                'success' => false,
                'message' => 'Das Ende muss nach dem Start liegen',
            ], 422);
        }

        if (TableBlock::overlapsTable($block->table_id, $start, $end, $block->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Der Zeitraum überschneidet sich mit einer bestehenden Sperrung',
            ], 422);
        }

        $block->update([
            'start_time' => $start,
            'end_time' => $end,
            'reason' => array_key_exists('reason', $validated)
                ? $validated['reason']
                : $block->reason,
        ]);

        return $this->success($block->fresh());
    }

    public function destroy(string $id): JsonResponse
    {
        $block = TableBlock::query()->find($id);

        if (! $block) {
            return $this->notFound();
        }

        $block->delete();

        return $this->success(null);
    }
}
