<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\ScoringRule;
use App\Models\Task;

/** Plain rules, no AI. Every point in a score comes with the rule that gave it. */
class Scoring
{
    public const FIELDS = ['email', 'phone', 'whatsapp', 'website', 'industry', 'location', 'company_name', 'source', 'status', 'priority', 'estimated_value', 'follow_ups'];

    public const OPERATORS = ['filled', 'valid_email', 'valid_phone', 'equals', 'contains', 'in', 'at_least'];

    public static function apply(Lead $lead, $rules = null): void
    {
        $rules ??= ScoringRule::where('active', true)->orderBy('id')->get();
        $followUps = $lead->exists ? Task::where('subject_type', 'lead')->where('subject_id', $lead->id)->where('type', 'follow_up')->count() : 0;
        $matched = [];
        foreach ($rules as $rule) {
            $actual = $rule->field === 'follow_ups' ? $followUps : $lead->{$rule->field};
            if (self::matches($rule->operator, $actual, (string) $rule->value)) {
                $matched[] = ['rule' => $rule->label, 'points' => $rule->points];
            }
        }
        $lead->score = max(0, array_sum(array_column($matched, 'points')));
        $lead->score_detail = $matched;
    }

    private static function matches(string $operator, mixed $actual, string $expected): bool
    {
        $text = mb_strtolower(trim((string) $actual));
        $expected = mb_strtolower(trim($expected));

        return match ($operator) {
            'filled' => $text !== '',
            'valid_email' => filter_var($text, FILTER_VALIDATE_EMAIL) !== false,
            'valid_phone' => (bool) preg_match('/^\+?[\d\s().-]+$/', $text) && strlen(preg_replace('/\D/', '', $text)) >= 7 && strlen(preg_replace('/\D/', '', $text)) <= 15,
            'equals' => $text === $expected && $text !== '',
            'contains' => $expected !== '' && str_contains($text, $expected),
            'in' => $text !== '' && in_array($text, array_map('trim', explode(',', $expected)), true),
            'at_least' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            default => false,
        };
    }
}
