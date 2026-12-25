<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Note;
use App\Models\Tag;
use App\Models\Task;
use App\Services\Records;
use App\Services\Timeline;
use App\Support\Access;
use App\Support\Entities;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** List, show, create, change and delete for leads, contacts, companies, deals and tasks. */
class RecordController
{
    private function type(Request $request): string { return Entities::SUBJECTS[$request->route()->defaults['entity']]; }

    private function find(Request $request): object { return Entities::MODELS[$this->type($request)]::findOrFail((int) $request->route('id')); }

    public function index(Request $request)
    {
        $type = $this->type($request);
        $sort = in_array($request->query('sort'), ['name', 'title', 'created_at', 'score', 'due_at', 'value', 'estimated_value'], true) ? $request->query('sort') : null;
        $columns = DB::getSchemaBuilder()->getColumnListing((new (Entities::MODELS[$type]))->getTable());
        $query = Entities::query($type, $request->query());
        if ($sort && in_array($sort, $columns, true)) {
            $query->orderBy($sort, $request->query('direction') === 'asc' ? 'asc' : 'desc');
        } elseif ($type === 'task') {
            $query->orderByRaw('due_at is null')->orderBy('due_at');
        }
        $page = $query->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 25), 1), 200));
        $this->attachTags($type, $page->getCollection());

        return $page;
    }

    private function attachTags(string $type, $records): void
    {
        $tags = DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')->where('tags.organization_id', Tenant::id())
            ->where('subject_type', $type)->whereIn('subject_id', $records->pluck('id'))->get(['subject_id', 'name'])->groupBy('subject_id');
        $records->each(fn ($r) => $r->setAttribute('tags', ($tags[$r->id] ?? collect())->pluck('name')->values()));
    }

    public function show(Request $request)
    {
        $type = $this->type($request);
        $record = $this->find($request);
        $this->attachTags($type, collect([$record]));
        $related = [];
        if ($type === 'deal') {
            $record->load(['stage', 'company', 'contact']);
            $related['history'] = DealStageHistory::where('deal_id', $record->id)->orderByDesc('id')->get();
        }
        if ($type === 'contact') {
            $record->load('company');
            $related['deals'] = Deal::where('contact_id', $record->id)->get();
        }
        if ($type === 'company') {
            $related['contacts'] = Entities::query('contact', ['company_id' => $record->id])->limit(200)->get();
            $related['deals'] = Deal::where('company_id', $record->id)->get();
        }
        if ($type === 'lead') {
            $related['deals'] = Deal::where('lead_id', $record->id)->get();
        }
        $subject = ['subject_type' => $type, 'subject_id' => $record->id];

        return $related + [
            'record' => $record,
            'can_edit' => Access::canEdit($record),
            'notes' => Note::where($subject)->orderByDesc('id')->limit(100)->get(),
            'activities' => Activity::where($subject)->orderByDesc('id')->limit(200)->get(),
            'tasks' => Task::where($subject)->orderByRaw('due_at is null')->orderBy('due_at')->limit(100)->get(),
        ];
    }

    public function store(Request $request)
    {
        Access::require('sales');

        return response()->json(DB::transaction(fn () => Records::save($this->type($request), $request->all())), 201);
    }

    public function update(Request $request)
    {
        Access::require('sales');
        $record = $this->find($request);
        Access::edit($record);

        return DB::transaction(fn () => Records::save($this->type($request), $request->all(), $record));
    }

    public function destroy(Request $request)
    {
        $type = $this->type($request);
        $record = $this->find($request);
        if ($type === 'task') {
            Access::require('sales');
            Access::edit($record);
        } else {
            Access::require('manager');
        }
        DB::transaction(function () use ($type, $record) {
            $subject = ['subject_type' => $type, 'subject_id' => $record->id];
            Note::where($subject)->delete();
            Activity::where($subject)->delete();
            Task::where($subject)->delete();
            DB::table('taggables')->where($subject)->delete();
            $record->delete();
            Timeline::audit($type.'.deleted', '#'.$record->id.' '.($record->name ?? $record->title));
        });

        return ['ok' => true];
    }

    public function note(Request $request)
    {
        Access::require('sales');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $record = $this->find($request);
        $type = $this->type($request);
        $note = Note::create(['subject_type' => $type, 'subject_id' => $record->id, 'user_id' => auth()->id(), 'body' => $data['body']]);
        Timeline::add($type, $record->id, 'note', 'Note added: '.mb_substr($data['body'], 0, 200));

        return response()->json($note, 201);
    }

    public function tags(Request $request)
    {
        Access::require('sales');
        $data = $request->validate(['tags' => ['present', 'array', 'max:30'], 'tags.*' => ['string', 'max:40']]);
        $record = $this->find($request);
        Access::edit($record);
        $type = $this->type($request);
        DB::transaction(function () use ($data, $record, $type) {
            $ids = collect($data['tags'])->map(fn ($n) => trim($n))->filter()->unique()->map(fn ($n) => Tag::firstOrCreate(['name' => $n])->id);
            DB::table('taggables')->where('subject_type', $type)->where('subject_id', $record->id)->delete();
            DB::table('taggables')->insert($ids->unique()->map(fn ($id) => ['tag_id' => $id, 'subject_type' => $type, 'subject_id' => $record->id])->values()->all());
            Timeline::add($type, $record->id, 'tags', 'Tags changed');
        });

        return ['ok' => true];
    }

    public function customFields() { return CustomField::orderBy('id')->get(); }
}
