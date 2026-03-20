<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChangeLogResource;
use App\Models\ChangeLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChangeLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'entity_type' => ['sometimes', 'string'],
            'entity_id' => ['sometimes', 'integer'],
            'user_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ChangeLog::query()->orderByDesc('created_at');

        if ($request->filled('entity_type') && $request->filled('entity_id')) {
            $query->forEntity($request->input('entity_type'), $request->integer('entity_id'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        return ChangeLogResource::collection(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function show(ChangeLog $changeLog): ChangeLogResource
    {
        return new ChangeLogResource($changeLog);
    }
}
