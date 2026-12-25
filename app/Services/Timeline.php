<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class Timeline
{
    public static function add(string $subject, int $id, string $type, string $body): void
    {
        Activity::create(['subject_type' => $subject, 'subject_id' => $id, 'user_id' => Auth::id(), 'type' => $type, 'body' => mb_substr($body, 0, 2000)]);
    }

    public static function audit(string $action, string $detail = ''): void
    {
        AuditLog::create(['user_id' => Auth::id(), 'action' => $action, 'detail' => mb_substr($detail, 0, 500), 'created_at' => now()]);
    }
}
