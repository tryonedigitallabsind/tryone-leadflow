<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** What each record type accepts, searches, filters and exports. */
class Entities
{
    // Plural route name => singular subject type.
    public const SUBJECTS = ['leads' => 'lead', 'contacts' => 'contact', 'companies' => 'company', 'deals' => 'deal', 'tasks' => 'task'];

    public const MODELS = ['lead' => Lead::class, 'contact' => Contact::class, 'company' => Company::class, 'deal' => Deal::class, 'task' => Task::class];

    public const SEARCH = [
        'lead' => ['name', 'company_name', 'email', 'phone', 'website', 'location'],
        'contact' => ['name', 'email', 'phone', 'job_title'],
        'company' => ['name', 'website', 'industry', 'location'],
        'deal' => ['title'],
        'task' => ['title', 'description'],
    ];

    public const FILTERS = [
        'lead' => ['status', 'source', 'priority', 'industry', 'owner_id'],
        'contact' => ['company_id', 'owner_id'],
        'company' => ['industry', 'owner_id'],
        'deal' => ['status', 'pipeline_id', 'stage_id', 'owner_id', 'company_id', 'contact_id', 'lead_id'],
        'task' => ['status', 'type', 'priority', 'owner_id', 'subject_type', 'subject_id'],
    ];

    public const EXPORT = [
        'lead' => ['name', 'company_name', 'email', 'phone', 'whatsapp', 'website', 'location', 'industry', 'source', 'status', 'priority', 'estimated_value', 'score', 'notes', 'created_at'],
        'contact' => ['name', 'email', 'phone', 'job_title', 'address', 'notes', 'created_at'],
        'company' => ['name', 'website', 'industry', 'size', 'location', 'notes', 'created_at'],
        'deal' => ['title', 'value', 'probability', 'status', 'expected_close', 'lost_reason', 'created_at'],
        'task' => ['title', 'type', 'due_at', 'priority', 'status', 'completed_at'],
    ];

    /** A foreign key that must point inside the current organization. */
    public static function inOrg(string $table): array
    {
        return ['nullable', 'integer', Rule::exists($table, 'id')->where('organization_id', Tenant::id())];
    }

    public static function rules(string $type): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $long = ['nullable', 'string', 'max:5000'];
        $email = ['nullable', 'email', 'max:255'];
        $phone = ['nullable', 'string', 'max:40'];
        // Only http(s) so a stored link can never run script.
        $website = ['nullable', 'string', 'max:255', 'regex:~^(https?://)?[A-Za-z0-9.-]+\.[A-Za-z]{2,}(:\d+)?([/?#]\S*)?$~'];
        $owner = ['nullable', 'integer', Rule::in(Access::memberIds())];
        $money = ['nullable', 'numeric', 'min:0', 'max:999999999999'];
        $priority = [Rule::in(config('leadflow.priorities'))];

        return match ($type) {
            'lead' => ['name' => ['required', 'string', 'max:255'], 'company_name' => $text, 'email' => $email, 'phone' => $phone, 'whatsapp' => $phone,
                'website' => $website, 'location' => $text, 'industry' => ['nullable', 'string', 'max:100'], 'source' => [Rule::in(config('leadflow.sources'))],
                'status' => [Rule::in(config('leadflow.lead_statuses'))], 'owner_id' => $owner, 'priority' => $priority,
                'estimated_value' => $money, 'notes' => $long],
            'contact' => ['name' => ['required', 'string', 'max:255'], 'email' => $email, 'phone' => $phone, 'job_title' => ['nullable', 'string', 'max:100'],
                'company_id' => self::inOrg('companies'), 'address' => ['nullable', 'string', 'max:500'], 'notes' => $long, 'owner_id' => $owner],
            'company' => ['name' => ['required', 'string', 'max:255'], 'website' => $website, 'industry' => ['nullable', 'string', 'max:100'],
                'size' => ['nullable', 'string', 'max:40'], 'location' => $text, 'notes' => $long, 'owner_id' => $owner],
            'deal' => ['title' => ['required', 'string', 'max:255'], 'value' => ['numeric', 'min:0', 'max:999999999999'], 'expected_close' => ['nullable', 'date'],
                'owner_id' => $owner, 'lead_id' => self::inOrg('leads'), 'contact_id' => self::inOrg('contacts'), 'company_id' => self::inOrg('companies'),
                'stage_id' => self::inOrg('pipeline_stages'), 'probability' => ['nullable', 'integer', 'between:0,100'],
                'lost_reason' => ['nullable', 'string', 'max:500'], 'notes' => $long],
            'task' => ['title' => ['required', 'string', 'max:255'], 'description' => $long, 'type' => [Rule::in(['task', 'follow_up'])],
                'due_at' => ['nullable', 'date'], 'remind_at' => ['nullable', 'date'], 'priority' => $priority, 'status' => [Rule::in(['open', 'completed'])],
                'owner_id' => $owner, 'recurrence' => [Rule::in(['none', 'daily', 'weekly', 'monthly'])],
                'subject_type' => ['nullable', Rule::in(['lead', 'contact', 'company', 'deal']), 'required_with:subject_id'],
                'subject_id' => ['nullable', 'integer', 'required_with:subject_type']],
        };
    }

    /** Validates the custom field values defined by this organization. */
    public static function custom(string $type, array $input, array $current = []): array
    {
        $rules = [];
        foreach (CustomField::where('entity', $type)->get() as $field) {
            $options = $field->options ?? [];
            $rules[$field->key] = match ($field->type) {
                'number' => ['nullable', 'numeric'],
                'date' => ['nullable', 'date'],
                'boolean' => ['nullable', 'boolean'],
                'dropdown' => ['nullable', Rule::in($options)],
                'multiselect' => ['nullable', 'array'],
                default => ['nullable', 'string', 'max:2000'],
            };
            if ($field->type === 'multiselect') {
                $rules[$field->key.'.*'] = [Rule::in($options)];
            }
        }
        $values = $rules ? validator($input, $rules)->validate() : [];

        return array_merge($current, $values);
    }

    public static function query(string $type, array $params): Builder
    {
        $query = self::MODELS[$type]::query();
        foreach (self::FILTERS[$type] as $field) {
            if (isset($params[$field]) && $params[$field] !== '' && is_scalar($params[$field])) {
                $query->where($field, $params[$field]);
            }
        }
        $term = is_string($params['q'] ?? null) ? trim($params['q']) : '';
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function (Builder $q) use ($type, $like) {
                foreach (self::SEARCH[$type] as $column) {
                    $q->orWhereRaw("$column like ? escape '!'", [$like]);
                }
            });
        }
        if (in_array($type, ['lead', 'contact', 'company', 'deal'], true) && is_string($params['tag'] ?? null) && $params['tag'] !== '') {
            $query->whereIn('id', fn ($q) => $q->select('subject_id')->from('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
                ->where('tags.organization_id', Tenant::id())->where('tags.name', $params['tag'])->where('subject_type', $type));
        }
        if ($type === 'lead') {
            ! empty($params['archived']) ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
        }
        if ($type === 'task') {
            if (($params['due'] ?? '') === 'overdue') {
                $query->where('status', 'open')->where('due_at', '<', now());
            } elseif (($params['due'] ?? '') === 'upcoming') {
                $query->where('status', 'open')->where('due_at', '>=', now());
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (is_string($params[$key] ?? null) && strtotime($params[$key])) {
                $query->whereDate($type === 'task' ? 'due_at' : 'created_at', $operator, $params[$key]);
            }
        }

        return $query;
    }
}
