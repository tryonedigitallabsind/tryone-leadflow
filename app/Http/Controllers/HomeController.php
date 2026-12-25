<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\SavedFilter;
use App\Services\Reports;
use App\Support\Access;
use App\Support\Entities;
use Illuminate\Http\Request;

/** Reports, global search, saved filters and notifications. */
class HomeController
{
    public function reports(Request $request) { return Reports::build($request->query()); }

    public function search(Request $request)
    {
        $term = trim((string) $request->query('q'));
        if (mb_strlen($term) < 2) {
            return ['leads' => [], 'contacts' => [], 'companies' => [], 'deals' => [], 'tasks' => []];
        }
        $results = [];
        foreach (Entities::SUBJECTS as $plural => $type) {
            $results[$plural] = Entities::query($type, ['q' => $term])->orderByDesc('id')->limit(8)->get();
        }

        return $results;
    }

    public function filters(Request $request)
    {
        return SavedFilter::where(fn ($q) => $q->where('user_id', auth()->id())->orWhere('shared', true))
            ->when($request->query('entity'), fn ($q, $e) => $q->where('entity', $e))->orderBy('name')->get();
    }

    public function saveFilter(Request $request)
    {
        $data = $request->validate(['entity' => ['required', 'in:lead,contact,company,deal,task'], 'name' => ['required', 'string', 'max:60'],
            'query' => ['required', 'array', 'max:20'], 'query.*' => ['nullable', 'string', 'max:200'], 'shared' => ['boolean']]);
        if (! empty($data['shared'])) {
            Access::require('manager');
        }

        return response()->json(SavedFilter::create($data + ['user_id' => auth()->id()]), 201);
    }

    public function destroyFilter(int $id)
    {
        $filter = SavedFilter::findOrFail($id);
        if ((int) $filter->user_id !== (int) auth()->id()) {
            abort_unless($filter->shared, 404);
            Access::require('manager');
        }
        $filter->delete();

        return ['ok' => true];
    }

    public function notifications()
    {
        $mine = fn () => AppNotification::where('user_id', auth()->id());

        return ['unread' => $mine()->whereNull('read_at')->count(), 'items' => $mine()->orderByDesc('id')->limit(100)->get()];
    }

    public function read(Request $request)
    {
        AppNotification::where('user_id', auth()->id())->whereNull('read_at')
            ->when($request->input('id'), fn ($q, $id) => $q->where('id', (int) $id))->update(['read_at' => now()]);

        return ['ok' => true];
    }
}
