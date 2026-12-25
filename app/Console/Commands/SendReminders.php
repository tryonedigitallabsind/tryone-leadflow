<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskReminder;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendReminders extends Command
{
    protected $signature = 'leadflow:reminders';

    protected $description = 'Create in-app and email reminders for tasks whose reminder time has arrived';

    public function handle(): int
    {
        $sent = 0;
        foreach (Organization::query()->lazyById() as $organization) {
            Tenant::run($organization->id, function () use ($organization, &$sent) {
                $due = Task::where('status', 'open')->whereNotNull('remind_at')->whereNull('reminded_at')->where('remind_at', '<=', now());
                foreach ($due->lazyById() as $task) {
                    // Claim first, so overlapping runs cannot send twice.
                    if (Task::whereKey($task->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) !== 1) {
                        continue;
                    }
                    $member = $task->owner_id && DB::table('organization_members')->where('organization_id', $organization->id)->where('user_id', $task->owner_id)->exists();
                    if (! $member) {
                        continue;
                    }
                    AppNotification::create(['user_id' => $task->owner_id, 'title' => 'Reminder: '.$task->title, 'link' => '#/tasks']);
                    $sent++;
                    try {
                        User::find($task->owner_id)->notify(new TaskReminder($task->title, $task->due_at?->setTimezone($organization->timezone)->format('d M Y H:i') ?? ''));
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }
        $this->info("Reminders: $sent");

        return self::SUCCESS;
    }
}
