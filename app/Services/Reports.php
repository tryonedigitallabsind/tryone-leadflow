<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Support\Access;

/** Every number here is counted from stored records; nothing is estimated or sampled. */
class Reports
{
    public static function build(array $filters): array
    {
        $value = fn (string $key) => is_scalar($filters[$key] ?? null) && $filters[$key] !== '' ? $filters[$key] : null;
        $dated = function ($query, string $column = 'created_at') use ($value) {
            if ($value('from') && strtotime($value('from'))) {
                $query->whereDate($column, '>=', $value('from'));
            }
            if ($value('to') && strtotime($value('to'))) {
                $query->whereDate($column, '<=', $value('to'));
            }

            return $query;
        };
        $leadFilter = function ($query) use ($value) {
            foreach (['owner_id', 'source', 'industry'] as $field) {
                if ($value($field) !== null) {
                    $query->where($field, $value($field));
                }
            }

            return $query->whereNull('merged_into_id');
        };
        $leads = fn () => $leadFilter($dated(Lead::query()));
        $deals = function () use ($value, $dated, $leadFilter) {
            $query = $dated(Deal::query());
            foreach (['owner_id' => 'owner_id', 'pipeline_id' => 'pipeline_id', 'deal_status' => 'status'] as $key => $column) {
                if ($value($key) !== null) {
                    $query->where($column, $value($key));
                }
            }
            // Source and industry belong to the lead a deal came from.
            if ($value('source') !== null || $value('industry') !== null) {
                $query->whereIn('lead_id', $leadFilter(Lead::query())->select('id'));
            }

            return $query;
        };
        $tasks = function () use ($value) {
            $query = Task::query();
            if ($value('owner_id') !== null) {
                $query->where('owner_id', $value('owner_id'));
            }

            return $query;
        };

        $total = $leads()->count();
        $converted = $leads()->whereNotNull('converted_at')->count();
        $all = $deals()->get(['id', 'owner_id', 'status', 'value', 'probability']);
        $open = $all->where('status', 'open');
        $won = $all->where('status', 'won');
        $lost = $all->where('status', 'lost');
        $names = User::whereIn('id', Access::memberIds())->pluck('name', 'id');
        $performance = $names->map(fn ($name, $id) => [
            'user_id' => $id, 'name' => $name,
            'leads' => $leads()->where('owner_id', $id)->count(),
            'won' => $won->where('owner_id', $id)->count(),
            'won_value' => round($won->where('owner_id', $id)->sum('value'), 2),
            'open_value' => round($open->where('owner_id', $id)->sum('value'), 2),
        ])->values();

        return [
            'leads' => [
                'total' => $total,
                'new' => $leads()->where('status', 'new')->count(),
                'qualified' => $leads()->where('status', 'qualified')->count(),
                'converted' => $converted,
                'conversion_rate' => $total ? round($converted / $total * 100, 1) : 0,
                'sources' => $leads()->selectRaw('source, count(*) as total')->groupBy('source')->orderByDesc('total')->get(),
                'statuses' => $leads()->selectRaw('status, count(*) as total')->groupBy('status')->get(),
            ],
            'deals' => [
                'active' => $open->count(), 'won' => $won->count(), 'lost' => $lost->count(),
                'pipeline_value' => round($open->sum('value'), 2),
                'weighted_value' => round($open->sum(fn ($d) => $d->value * $d->probability / 100), 2),
                'won_value' => round($won->sum('value'), 2),
                'win_rate' => $won->count() + $lost->count() ? round($won->count() / ($won->count() + $lost->count()) * 100, 1) : 0,
            ],
            'tasks' => [
                'overdue_follow_ups' => $tasks()->where('type', 'follow_up')->where('status', 'open')->where('due_at', '<', now())->count(),
                'overdue' => $tasks()->where('status', 'open')->where('due_at', '<', now())->count(),
                'open' => $tasks()->where('status', 'open')->count(),
                'completed' => $dated($tasks()->where('status', 'completed'), 'completed_at')->count(),
            ],
            'performance' => $performance,
        ];
    }
}
