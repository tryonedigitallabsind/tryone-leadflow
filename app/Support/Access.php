<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Role checks. Levels: viewer 0, sales 1, manager 2, admin 3. */
class Access
{
    public const LEVELS = ['viewer' => 0, 'sales' => 1, 'manager' => 2, 'admin' => 3];

    public static function role(): string { return request()->attributes->get('member')?->role ?? 'viewer'; }

    public static function require(string $role): void
    {
        abort_unless(self::LEVELS[self::role()] >= self::LEVELS[$role], 403, 'Your role does not allow this.');
    }

    /** Sales executives change their own or unassigned records; managers and admins change anything. */
    public static function canEdit($record): bool
    {
        $level = self::LEVELS[self::role()];

        return $level >= 2 || ($level === 1 && ($record->owner_id === null || (int) $record->owner_id === (int) auth()->id()));
    }

    public static function edit($record): void
    {
        abort_unless(self::canEdit($record), 403, 'You can only change your own or unassigned records.');
    }

    public static function memberIds(): array
    {
        return DB::table('organization_members')->where('organization_id', Tenant::id())->pluck('user_id')->all();
    }
}
