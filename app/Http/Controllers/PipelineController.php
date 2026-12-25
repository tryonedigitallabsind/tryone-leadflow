<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\Organizations;
use App\Services\Timeline;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PipelineController
{
    public function index() { return Pipeline::with('stages')->orderByDesc('is_default')->orderBy('id')->get(); }

    /** The kanban board: stages with their deals and totals. */
    public function board(Request $request, int $id)
    {
        $pipeline = Pipeline::with('stages')->findOrFail($id);
        $deals = Deal::with(['company', 'contact'])->where('pipeline_id', $pipeline->id)->orderByDesc('id')->limit(1000)->get();
        $open = $deals->where('status', 'open');

        return [
            'pipeline' => $pipeline, 'deals' => $deals->values(),
            'open_value' => round($open->sum('value'), 2),
            'weighted_value' => round($open->sum(fn ($d) => $d->value * $d->probability / 100), 2),
        ];
    }

    public function store(Request $request)
    {
        Access::require('manager');
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $pipeline = DB::transaction(fn () => Organizations::pipeline($data['name']));
        Timeline::audit('pipeline.created', $pipeline->name);

        return response()->json($pipeline->load('stages'), 201);
    }

    /** Renames a pipeline and replaces its stage list. Stages that still hold deals cannot be removed. */
    public function update(Request $request, int $id)
    {
        Access::require('manager');
        $pipeline = Pipeline::with('stages')->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'stages' => ['required', 'array', 'min:2', 'max:20'],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'max:60'],
            'stages.*.probability' => ['required', 'integer', 'between:0,100'],
            'stages.*.type' => ['required', 'in:open,won,lost'],
        ]);
        if (! collect($data['stages'])->contains('type', 'open')) {
            throw ValidationException::withMessages(['stages' => 'Keep at least one open stage.']);
        }
        DB::transaction(function () use ($pipeline, $data) {
            $pipeline->update(['name' => $data['name']]);
            $existing = $pipeline->stages->keyBy('id');
            $kept = [];
            foreach ($data['stages'] as $position => $row) {
                $values = ['name' => $row['name'], 'probability' => $row['probability'], 'type' => $row['type'], 'position' => $position];
                if (! empty($row['id'])) {
                    $stage = $existing->get($row['id']) ?? abort(422, 'Unknown stage.');
                    if ($stage->type !== $row['type'] && Deal::where('stage_id', $stage->id)->exists()) {
                        throw ValidationException::withMessages(['stages' => 'Move the deals out of "'.$stage->name.'" before changing its type.']);
                    }
                    $stage->update($values);
                    $kept[] = $stage->id;
                } else {
                    $kept[] = PipelineStage::create($values + ['pipeline_id' => $pipeline->id])->id;
                }
            }
            foreach ($existing->except($kept) as $stage) {
                if (Deal::where('stage_id', $stage->id)->exists()) {
                    throw ValidationException::withMessages(['stages' => 'Move the deals out of "'.$stage->name.'" before removing it.']);
                }
                $stage->delete();
            }
        });
        Timeline::audit('pipeline.updated', $data['name']);

        return $pipeline->load('stages');
    }

    public function destroy(int $id)
    {
        Access::require('manager');
        $pipeline = Pipeline::findOrFail($id);
        abort_if($pipeline->is_default, 422, 'The default pipeline cannot be deleted.');
        abort_if(Deal::where('pipeline_id', $pipeline->id)->exists(), 422, 'Move or delete its deals first.');
        $pipeline->delete();
        Timeline::audit('pipeline.deleted', $pipeline->name);

        return ['ok' => true];
    }
}
