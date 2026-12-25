<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Task;
use App\Support\Access;
use App\Support\Entities;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** The one place records are created and changed, so API, screens and import behave the same. */
class Records
{
    public static function save(string $type, array $input, $record = null): object
    {
        $new = $record === null;
        $rules = Entities::rules($type);
        if (! $new) {
            $rules = array_map(fn ($r) => array_merge(['sometimes'], $r), $rules);
        }
        $data = validator($input, $rules)->validate();
        $record ??= new (Entities::MODELS[$type]);
        if ($new && ! array_key_exists('owner_id', $data)) {
            $data['owner_id'] = Auth::id();
        }
        // Sales executives cannot hand records to somebody else.
        if (Access::role() === 'sales' && array_key_exists('owner_id', $data)) {
            $owner = $data['owner_id'] === null ? null : (int) $data['owner_id'];
            $was = $new ? (int) Auth::id() : ($record->owner_id === null ? null : (int) $record->owner_id);
            abort_if($owner !== $was && $owner !== (int) Auth::id(), 403, 'Only managers can assign records to others.');
        }
        if (in_array($type, ['lead', 'contact', 'company', 'deal'], true) && (isset($input['custom']) || $new)) {
            $data['custom'] = Entities::custom($type, (array) ($input['custom'] ?? []), $record->custom ?? []);
        }

        return match ($type) {
            'lead' => self::lead($record, $data),
            'deal' => self::deal($record, $data),
            'task' => self::task($record, $data),
            default => self::plain($type, $record, $data),
        };
    }

    private static function plain(string $type, $record, array $data): object
    {
        $new = ! $record->exists;
        $record->fill($data);
        $changed = array_keys($record->getDirty());
        $record->save();
        if ($new) {
            Timeline::add($type, $record->id, 'created', ucfirst($type).' created');
        } elseif ($changed) {
            Timeline::add($type, $record->id, 'updated', 'Updated '.str_replace('_', ' ', implode(', ', $changed)));
        }

        return $record;
    }

    private static function lead(Lead $lead, array $data): Lead
    {
        $new = ! $lead->exists;
        $data = array_filter($data, fn ($v, $k) => ! ($v === null && in_array($k, ['source', 'status', 'priority'], true)), ARRAY_FILTER_USE_BOTH);
        $lead->fill($data);
        if ($new) {
            $lead->source ??= 'manual';
            $lead->status ??= 'new';
            $lead->priority ??= 'medium';
        }
        $status = ! $new && $lead->isDirty('status') ? $lead->getOriginal('status').' → '.$lead->status : null;
        $owner = ! $new && $lead->isDirty('owner_id');
        $changed = array_diff(array_keys($lead->getDirty()), ['status', 'owner_id', 'score', 'score_detail']);
        Scoring::apply($lead);
        $lead->save();
        if ($new) {
            Timeline::add('lead', $lead->id, 'created', 'Lead created');
        }
        if ($status) {
            Timeline::add('lead', $lead->id, 'status', 'Status changed: '.$status);
        }
        if ($owner) {
            Timeline::add('lead', $lead->id, 'owner', 'Owner changed');
        }
        if (! $new && $changed) {
            Timeline::add('lead', $lead->id, 'updated', 'Updated '.str_replace('_', ' ', implode(', ', $changed)));
        }

        return $lead;
    }

    private static function deal(Deal $deal, array $data): Deal
    {
        $new = ! $deal->exists;
        $stageId = $data['stage_id'] ?? null;
        unset($data['stage_id']);
        $probability = $data['probability'] ?? null;
        unset($data['probability']);
        $deal->fill($data);

        $from = $new ? null : PipelineStage::find($deal->stage_id);
        $stage = $stageId ? PipelineStage::findOrFail($stageId) : $from;
        if (! $stage) {
            $stage = PipelineStage::whereHas('pipeline', fn ($q) => $q->where('is_default', true))->orderBy('position')->first()
                ?? PipelineStage::orderBy('pipeline_id')->orderBy('position')->firstOrFail();
        }
        $moved = $new || $stage->id !== $from?->id;
        if ($moved) {
            if ($stage->type === 'lost' && blank($deal->lost_reason)) {
                throw ValidationException::withMessages(['lost_reason' => 'Give a reason for losing this deal.']);
            }
            $deal->pipeline_id = $stage->pipeline_id;
            $deal->stage_id = $stage->id;
            $deal->status = $stage->type;
            $deal->probability = $stage->probability;
            $deal->closed_at = $stage->type === 'open' ? null : now();
            if ($stage->type !== 'lost') {
                $deal->lost_reason = null;
            }
        }
        if ($probability !== null && $stage->type === 'open') {
            $deal->probability = $probability;
        }
        $changed = array_keys($deal->getDirty());
        $deal->save();
        if ($moved) {
            DealStageHistory::create(['deal_id' => $deal->id, 'from_stage' => $from?->name, 'to_stage' => $stage->name, 'user_id' => Auth::id(), 'created_at' => now()]);
            Timeline::add('deal', $deal->id, 'stage', $new ? 'Deal created in '.$stage->name : 'Stage: '.$from?->name.' → '.$stage->name);
        } elseif ($changed) {
            Timeline::add('deal', $deal->id, 'updated', 'Updated '.str_replace('_', ' ', implode(', ', $changed)));
        }

        return $deal;
    }

    private static function task(Task $task, array $data): Task
    {
        $new = ! $task->exists;
        $data = array_filter($data, fn ($v, $k) => ! ($v === null && in_array($k, ['type', 'priority', 'status', 'recurrence'], true)), ARRAY_FILTER_USE_BOTH);
        // Times arrive in the organization's timezone unless they carry an offset.
        $zone = \App\Models\Organization::find(\App\Support\Tenant::id())->timezone;
        foreach (['due_at', 'remind_at'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = CarbonImmutable::parse($data[$field], $zone)->utc();
            }
        }
        $task->fill($data);
        if ($new) {
            $task->type ??= 'task';
            $task->priority ??= 'medium';
            $task->status ??= 'open';
            $task->recurrence ??= 'none';
        }
        if ($task->subject_type && ($new || $task->isDirty(['subject_type', 'subject_id']))) {
            if (! Entities::MODELS[$task->subject_type]::whereKey($task->subject_id)->exists()) {
                throw ValidationException::withMessages(['subject_id' => 'That record does not exist.']);
            }
        }
        if ($task->isDirty('remind_at')) {
            $task->reminded_at = null;
        }
        $completedNow = $task->status === 'completed' && ($new || $task->isDirty('status'));
        if ($task->isDirty('status')) {
            $task->completed_at = $task->status === 'completed' ? now() : null;
        }
        $task->save();
        if ($task->subject_type && ($new || $completedNow)) {
            $label = $task->type === 'follow_up' ? 'Follow-up' : 'Task';
            Timeline::add($task->subject_type, $task->subject_id, 'task', $label.($completedNow ? ' completed: ' : ' added: ').$task->title);
        }
        if ($completedNow && $task->recurrence !== 'none' && $task->due_at) {
            $step = fn ($date) => $date === null ? null : match ($task->recurrence) {
                'daily' => $date->copy()->addDay(), 'weekly' => $date->copy()->addWeek(), default => $date->copy()->addMonthNoOverflow(),
            };
            $next = $task->replicate(['completed_at', 'reminded_at']);
            $next->status = 'open';
            $next->due_at = $step($task->due_at);
            $next->remind_at = $step($task->remind_at);
            $next->save();
            $task->forceFill(['recurrence' => 'none'])->save();
        }
        if ($task->subject_type === 'lead' && $task->type === 'follow_up' && ($lead = Lead::find($task->subject_id))) {
            Scoring::apply($lead);
            $lead->save();
        }

        return $task;
    }
}
