<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Note;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeadActions
{
    public static function digits(?string $phone): string
    {
        // The last ten digits, so "+91 98765 43210" and "9876543210" match.
        return substr(preg_replace('/\D/', '', (string) $phone), -10);
    }

    /** Other leads with the same email address or phone number. */
    public static function duplicates(Lead $lead)
    {
        $email = mb_strtolower((string) $lead->email);
        $phone = self::digits($lead->phone);
        if ($email === '' && strlen($phone) < 7) {
            return collect();
        }

        return Lead::where('id', '!=', $lead->id)->whereNull('merged_into_id')->get(['id', 'name', 'email', 'phone', 'status'])
            ->filter(fn ($other) => ($email !== '' && mb_strtolower((string) $other->email) === $email)
                || (strlen($phone) >= 7 && self::digits($other->phone) === $phone))->values();
    }

    /** Keeps $keep, fills its blanks from $drop and moves the history across. $drop is archived, not destroyed. */
    public static function merge(Lead $keep, Lead $drop): Lead
    {
        if ($keep->id === $drop->id || $drop->merged_into_id || $keep->merged_into_id) {
            throw ValidationException::withMessages(['lead_id' => 'These two leads cannot be merged.']);
        }

        return DB::transaction(function () use ($keep, $drop) {
            foreach (['company_name', 'email', 'phone', 'whatsapp', 'website', 'location', 'industry', 'estimated_value', 'owner_id'] as $field) {
                if (blank($keep->$field)) {
                    $keep->$field = $drop->$field;
                }
            }
            if (filled($drop->notes)) {
                $keep->notes = trim($keep->notes."\n".$drop->notes);
            }
            $keep->custom = array_merge($drop->custom ?? [], array_filter($keep->custom ?? [], fn ($v) => $v !== null && $v !== ''));
            foreach ([Note::class, Activity::class, Task::class] as $model) {
                $model::where('subject_type', 'lead')->where('subject_id', $drop->id)->update(['subject_id' => $keep->id]);
            }
            foreach (DB::table('taggables')->where('subject_type', 'lead')->where('subject_id', $drop->id)->pluck('tag_id') as $tag) {
                DB::table('taggables')->insertOrIgnore(['tag_id' => $tag, 'subject_type' => 'lead', 'subject_id' => $keep->id]);
            }
            DB::table('taggables')->where('subject_type', 'lead')->where('subject_id', $drop->id)->delete();
            Deal::where('lead_id', $drop->id)->update(['lead_id' => $keep->id]);
            $drop->forceFill(['archived_at' => now(), 'merged_into_id' => $keep->id])->save();
            Scoring::apply($keep);
            $keep->save();
            Timeline::add('lead', $keep->id, 'merged', 'Merged lead #'.$drop->id.' ('.$drop->name.') into this one');
            Timeline::audit('lead.merged', '#'.$drop->id.' into #'.$keep->id);

            return $keep;
        });
    }

    /** Creates the contact (and company), and a deal if asked. A lead converts once. */
    public static function convert(Lead $lead, ?array $deal): array
    {
        return DB::transaction(function () use ($lead, $deal) {
            // Claiming the row first stops two requests converting the same lead.
            if (Lead::whereKey($lead->id)->whereNull('converted_at')->update(['converted_at' => now()]) !== 1) {
                throw ValidationException::withMessages(['lead' => 'This lead was already converted.']);
            }
            $lead->refresh();
            $company = null;
            if (filled($lead->company_name)) {
                $company = Company::where('name', $lead->company_name)->first()
                    ?? Records::save('company', ['name' => $lead->company_name, 'website' => $lead->website, 'industry' => $lead->industry, 'location' => $lead->location]);
            }
            $contact = $lead->email ? Contact::whereRaw('lower(email) = ?', [mb_strtolower($lead->email)])->first() : null;
            $contact ??= Records::save('contact', ['name' => $lead->name, 'email' => $lead->email, 'phone' => $lead->phone, 'company_id' => $company?->id]);
            $created = null;
            if ($deal !== null) {
                $created = Records::save('deal', [
                    'title' => ($deal['title'] ?? null) ?: ($lead->company_name ?: $lead->name),
                    'value' => $deal['value'] ?? $lead->estimated_value ?? 0,
                    'stage_id' => $deal['stage_id'] ?? null,
                    'lead_id' => $lead->id, 'contact_id' => $contact->id, 'company_id' => $company?->id,
                ]);
            }
            $lead->status = 'converted';
            $lead->contact_id = $contact->id;
            Scoring::apply($lead);
            $lead->save();
            Timeline::add('lead', $lead->id, 'converted', 'Lead converted to a contact'.($created ? ' and a deal' : ''));

            return ['contact' => $contact, 'company' => $company, 'deal' => $created];
        });
    }
}
