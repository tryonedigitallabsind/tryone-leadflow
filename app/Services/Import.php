<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ImportJob;
use App\Models\Lead;
use App\Support\Entities;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Import
{
    public const FIELDS = [
        'lead' => ['name', 'company_name', 'email', 'phone', 'whatsapp', 'website', 'location', 'industry', 'source', 'status', 'priority', 'estimated_value', 'notes'],
        'contact' => ['name', 'email', 'phone', 'job_title', 'company_name', 'address', 'notes'],
        'company' => ['name', 'website', 'industry', 'size', 'location', 'notes'],
    ];

    /** Maps columns whose headings look like field names. */
    public static function guess(string $type, array $header): array
    {
        $map = [];
        $plain = fn ($s) => preg_replace('/[^a-z]/', '', strtolower($s));
        foreach (self::FIELDS[$type] as $field) {
            foreach ($header as $index => $column) {
                if ($plain($column) === $plain($field) || ($field === 'company_name' && $plain($column) === 'company')) {
                    $map[$field] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    /** Every row ends up counted: created, updated, skipped or failed, with a reason for the last two. */
    public static function run(ImportJob $job, array $mapping, string $duplicates): ImportJob
    {
        $type = $job->entity;
        if (! isset($mapping['name'])) {
            throw ValidationException::withMessages(['mapping' => 'Map a column to "name".']);
        }
        if (ImportJob::whereKey($job->id)->where('status', 'preview')->update(['status' => 'running']) !== 1) {
            throw ValidationException::withMessages(['import' => 'This import has already run.']);
        }
        [$header, $rows] = Csv::parse($job->content);
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $problems = [];
        $seen = self::existing($type);
        foreach ($rows as $line => $row) {
            $input = [];
            foreach ($mapping as $field => $index) {
                if (in_array($field, self::FIELDS[$type], true) && $index !== null && $index !== '') {
                    $value = trim((string) ($row[(int) $index] ?? ''));
                    if ($value !== '') {
                        $input[$field] = in_array($field, ['source', 'status', 'priority'], true) ? str_replace(' ', '_', strtolower($value)) : $value;
                    }
                }
            }
            if ($type === 'lead') {
                $input['source'] ??= 'import';
            }
            $keys = self::keys($type, $input);
            $match = null;
            foreach ($keys as $key) {
                $match ??= $seen[$key] ?? null;
            }
            try {
                if ($match && $duplicates === 'skip') {
                    $counts['skipped']++;
                    $problems[] = ['row' => $line, 'result' => 'skipped', 'reason' => 'Duplicate of an existing record (#'.$match.')', 'data' => $row];

                    continue;
                }
                $record = DB::transaction(function () use ($type, $input, $match, $duplicates) {
                    if ($type === 'contact' && ! empty($input['company_name'])) {
                        $input['company_id'] = (Company::where('name', $input['company_name'])->first()
                            ?? Records::save('company', ['name' => $input['company_name']]))->id;
                        unset($input['company_name']);
                    }
                    $existing = $match && $duplicates === 'update' ? Entities::MODELS[$type]::find($match) : null;
                    if ($existing && $type === 'lead' && $input['source'] === 'import') {
                        unset($input['source']);
                    }

                    return [Records::save($type, $input, $existing), (bool) $existing];
                });
                $counts[$record[1] ? 'updated' : 'created']++;
                foreach ($keys as $key) {
                    $seen[$key] = $record[0]->id;
                }
            } catch (ValidationException $e) {
                $counts['failed']++;
                $problems[] = ['row' => $line, 'result' => 'failed', 'reason' => implode(' ', $e->validator->errors()->all()), 'data' => $row];
            }
        }
        $job->forceFill($counts + ['status' => 'done', 'problems' => $problems, 'total' => count($rows), 'content' => null])->save();
        Timeline::audit('import.'.$type, $job->filename.': '.json_encode($counts));

        return $job;
    }

    private static function keys(string $type, array $data): array
    {
        $keys = [];
        if ($type === 'company') {
            if (! empty($data['name'])) {
                $keys[] = 'n:'.mb_strtolower($data['name']);
            }

            return $keys;
        }
        if (! empty($data['email'])) {
            $keys[] = 'e:'.mb_strtolower($data['email']);
        }
        $phone = LeadActions::digits($data['phone'] ?? null);
        if (strlen($phone) >= 7) {
            $keys[] = 'p:'.$phone;
        }

        return $keys;
    }

    private static function existing(string $type): array
    {
        $query = match ($type) {
            'lead' => Lead::whereNull('merged_into_id')->select('id', 'email', 'phone'),
            'contact' => Contact::select('id', 'email', 'phone'),
            'company' => Company::select('id', 'name'),
        };
        $map = [];
        foreach ($query->cursor() as $record) {
            foreach (self::keys($type, $record->getAttributes()) as $key) {
                $map[$key] ??= $record->id;
            }
        }

        return $map;
    }
}
