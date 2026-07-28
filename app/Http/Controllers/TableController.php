<?php

namespace App\Http\Controllers;

use App\Enums\TableStatus;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\Table;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TableController extends Controller
{
    use ApiResponses;

    public function index(): JsonResponse
    {
        return $this->success(Table::query()->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'capacity' => ['required', 'integer', 'min:1'],
            'is_online_bookable' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'canvas_data' => ['nullable', 'array'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $data = $validator->validated();
        $data['status'] = isset($data['status'])
            ? TableStatus::from($data['status'])
            : TableStatus::Active;

        $table = Table::query()->create($data);

        return $this->created($table);
    }

    public function show(string $id): JsonResponse
    {
        $table = Table::query()->find($id);

        if (! $table) {
            return $this->notFound();
        }

        return $this->success($table);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $table = Table::query()->find($id);

        if (! $table) {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:100'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'is_online_bookable' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'canvas_data' => ['nullable', 'array'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $data = $validator->validated();
        if (isset($data['status'])) {
            $data['status'] = TableStatus::from($data['status']);
        }

        $table->update($data);

        return $this->success($table);
    }

    public function destroy(string $id): JsonResponse
    {
        $table = Table::query()->find($id);

        if (! $table) {
            return $this->notFound();
        }

        $table->delete();

        return $this->success(null);
    }
}
