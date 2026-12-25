<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Task;
use App\Notifications\TaskReminder;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_login_logout_and_password_rules(): void
    {
        $this->postJson('/auth/register', ['name' => 'A', 'email' => 'a@x.com', 'password' => 'short', 'password_confirmation' => 'short', 'organization' => 'X'])->assertStatus(422);
        $this->signUp('a@x.com');
        $this->getJson('/auth/state')->assertOk()->assertJsonPath('role', 'admin')->assertJsonPath('organization.name', 'Acme');
        $this->postJson('/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/app-api/leads')->assertStatus(401);
        $this->postJson('/auth/login', ['email' => 'a@x.com', 'password' => 'wrong-password-1'])->assertStatus(422);
        $this->postJson('/auth/login', ['email' => 'a@x.com', 'password' => 'a-long-test-password1'])->assertOk();
        $this->getJson('/app-api/leads')->assertOk();
    }

    public function test_one_organization_can_never_reach_another(): void
    {
        $this->signUp('a@one.com', 'One');
        $lead = $this->lead(['name' => 'Secret lead', 'email' => 's@one.com']);
        $contact = $this->postJson('/app-api/contacts', ['name' => 'Secret contact'])->assertCreated()->json('id');
        $company = $this->postJson('/app-api/companies', ['name' => 'Secret co'])->assertCreated()->json('id');
        $deal = $this->postJson('/app-api/deals', ['title' => 'Secret deal', 'value' => 10])->assertCreated()->json();
        $task = $this->postJson('/app-api/tasks', ['title' => 'Secret task'])->assertCreated()->json('id');
        $token = $this->postJson('/app-api/tokens', ['name' => 't'])->assertCreated()->json('token');

        $this->flushSession();
        $this->signUp('b@two.com', 'Two');
        foreach (['leads' => $lead, 'contacts' => $contact, 'companies' => $company, 'deals' => $deal['id'], 'tasks' => $task] as $entity => $id) {
            $this->getJson("/app-api/$entity/$id")->assertNotFound();
            $this->putJson("/app-api/$entity/$id", ['name' => 'x', 'title' => 'x'])->assertNotFound();
            $this->deleteJson("/app-api/$entity/$id")->assertNotFound();
            $this->getJson("/app-api/$entity")->assertOk()->assertJsonPath('total', 0);
        }
        $this->getJson('/app-api/search?q=Secret')->assertJsonPath('leads', [])->assertJsonPath('deals', []);
        $this->getJson("/app-api/pipelines/{$deal['pipeline_id']}/board")->assertNotFound();
        // Foreign ids from the other organization are rejected, not silently linked.
        $this->postJson('/app-api/deals', ['title' => 'x', 'contact_id' => $contact])->assertStatus(422);
        $this->postJson('/app-api/deals', ['title' => 'x', 'stage_id' => $deal['stage_id']])->assertStatus(422);
        $this->postJson('/app-api/contacts', ['name' => 'x', 'company_id' => $company])->assertStatus(422);
        $this->postJson('/app-api/tasks', ['title' => 'x', 'subject_type' => 'lead', 'subject_id' => $lead])->assertStatus(422);
        $this->postJson('/app-api/leads', ['name' => 'x', 'owner_id' => 1])->assertStatus(422);
        $mine = $this->lead();
        $this->postJson("/app-api/leads/$mine/merge", ['lead_id' => $lead])->assertNotFound();
        $this->assertStringNotContainsString('Secret', $this->get('/app-api/export/leads')->getContent());
        // The first organization's token sees only its own data.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/leads', ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Secret lead');
        $this->getJson('/api/v1/leads', ['Authorization' => 'Bearer nope'])->assertStatus(401);
    }

    public function test_tenant_queries_return_nothing_without_an_organization(): void
    {
        $this->signUp();
        $this->lead();
        Tenant::set(null);
        $this->assertSame(0, Lead::count());
    }

    public function test_roles_are_enforced(): void
    {
        $admin = $this->signUp();
        $lead = $this->lead(['name' => 'Admins lead']);
        $sales = $this->member($admin, 'sales@x.com', 'sales');
        $viewer = $this->member($admin, 'viewer@x.com', 'viewer');
        $manager = $this->member($admin, 'manager@x.com', 'manager');

        $this->actingAs($viewer)->getJson('/app-api/leads')->assertOk();
        $this->postJson('/app-api/leads', ['name' => 'x'])->assertForbidden();
        $this->putJson("/app-api/leads/$lead", ['name' => 'x'])->assertForbidden();

        $this->actingAs($sales);
        $own = $this->lead(['name' => 'Sales lead']);
        $this->putJson("/app-api/leads/$own", ['status' => 'contacted'])->assertOk();
        $this->putJson("/app-api/leads/$lead", ['name' => 'x'])->assertForbidden();
        $this->putJson("/app-api/leads/$own", ['owner_id' => $admin->id])->assertForbidden();
        $this->deleteJson("/app-api/leads/$own")->assertForbidden();
        $this->get('/app-api/export/leads')->assertForbidden();
        $this->postJson('/app-api/pipelines', ['name' => 'x'])->assertForbidden();
        $this->postJson('/app-api/invitations', ['email' => 'z@x.com', 'role' => 'admin'])->assertForbidden();
        $this->getJson('/app-api/audit')->assertForbidden();

        $this->actingAs($manager)->putJson("/app-api/leads/$own", ['owner_id' => $manager->id])->assertOk();
        $this->deleteJson("/app-api/leads/$own")->assertOk();
        $this->getJson('/app-api/audit')->assertForbidden();

        $members = $this->actingAs($admin)->getJson('/app-api/users')->json();
        $this->putJson('/app-api/users/'.$members[0]['id'], ['role' => 'viewer'])->assertStatus(422);
        $this->deleteJson('/app-api/users/'.$members[0]['id'])->assertStatus(422);
        $this->deleteJson('/app-api/users/'.$members[1]['id'])->assertOk();
        $this->actingAs($sales)->getJson('/app-api/leads')->assertForbidden();
    }

    public function test_scoring_explains_itself_and_follows_rule_changes(): void
    {
        $this->signUp();
        $id = $this->lead(['email' => 'r@x.com', 'phone' => '+91 98765 43210', 'estimated_value' => 90000]);
        $lead = $this->getJson("/app-api/leads/$id")->json('record');
        $this->assertSame(50, $lead['score']);
        $this->assertSame(['Valid email', 'Valid phone', 'Estimated value 50,000 or more'], array_column($lead['score_detail'], 'rule'));
        $this->postJson('/app-api/tasks', ['title' => 'Call', 'type' => 'follow_up', 'subject_type' => 'lead', 'subject_id' => $id])->assertCreated();
        $this->getJson("/app-api/leads/$id")->assertJsonPath('record.score', 60);
        $this->postJson('/app-api/scoring', ['label' => 'Has name', 'field' => 'location', 'operator' => 'filled', 'points' => 5])->assertSuccessful();
        $this->putJson("/app-api/leads/$id", ['location' => 'Siliguri'])->assertOk()->assertJsonPath('score', 65);
    }

    public function test_duplicates_merge_and_single_conversion(): void
    {
        $this->signUp();
        $a = $this->lead(['name' => 'A', 'email' => 'same@x.com', 'company_name' => 'Hill Co']);
        $b = $this->lead(['name' => 'B', 'email' => 'SAME@x.com', 'phone' => '9876543210']);
        $this->postJson("/app-api/leads/$b/notes", ['body' => 'from B'])->assertCreated();
        $this->getJson("/app-api/leads/$a/duplicates")->assertJsonPath('0.id', $b);
        $this->postJson("/app-api/leads/$a/merge", ['lead_id' => $b])->assertOk()->assertJsonPath('phone', '9876543210');
        $this->getJson("/app-api/leads/$a")->assertJsonPath('notes.0.body', 'from B');
        $this->getJson('/app-api/leads')->assertJsonPath('total', 1);
        $this->postJson("/app-api/leads/$a/merge", ['lead_id' => $b])->assertStatus(422);

        $result = $this->postJson("/app-api/leads/$a/convert", ['value' => 1000])->assertOk()->json();
        $this->assertSame('Hill Co', $result['company']['name']);
        $this->assertSame('same@x.com', $result['contact']['email']);
        $this->assertSame($a, $result['deal']['lead_id']);
        $this->postJson("/app-api/leads/$a/convert")->assertStatus(422);
    }

    public function test_pipeline_stages_drive_deal_status_and_values(): void
    {
        $this->signUp();
        $pipeline = $this->getJson('/app-api/pipelines')->assertJsonCount(7, '0.stages')->json('0');
        [$new, , $qualified, , , $won, $lost] = array_column($pipeline['stages'], 'id');
        $deal = $this->postJson('/app-api/deals', ['title' => 'Big', 'value' => 1000, 'stage_id' => $new])->assertCreated()->assertJsonPath('probability', 10)->json('id');
        $this->putJson("/app-api/deals/$deal", ['stage_id' => $qualified])->assertOk();
        $this->getJson("/app-api/pipelines/{$pipeline['id']}/board")->assertJsonPath('open_value', 1000)->assertJsonPath('weighted_value', 400);
        $this->putJson("/app-api/deals/$deal", ['stage_id' => $lost])->assertStatus(422);
        $this->putJson("/app-api/deals/$deal", ['stage_id' => $lost, 'lost_reason' => 'Budget'])->assertOk()->assertJsonPath('status', 'lost');
        $this->putJson("/app-api/deals/$deal", ['stage_id' => $won])->assertOk()->assertJsonPath('status', 'won')->assertJsonPath('lost_reason', null);
        $this->getJson("/app-api/deals/$deal")->assertJsonCount(4, 'history');
        $this->getJson('/app-api/reports')->assertJsonPath('deals.won', 1)->assertJsonPath('deals.won_value', 1000)->assertJsonPath('deals.active', 0);
        // A stage that holds deals cannot be removed.
        $stages = array_values(array_filter($pipeline['stages'], fn ($s) => $s['id'] !== $won));
        $this->putJson("/app-api/pipelines/{$pipeline['id']}", ['name' => 'P', 'stages' => $stages])->assertStatus(422);
        $this->assertSame(7, \App\Models\PipelineStage::withoutGlobalScopes()->count());
    }

    public function test_tasks_recur_and_reminders_are_sent_once(): void
    {
        Notification::fake();
        $user = $this->signUp();
        $org = $user->fresh()->current_organization_id;
        $id = $this->postJson('/app-api/tasks', ['title' => 'Weekly call', 'due_at' => now()->subDay()->toIso8601String(),
            'remind_at' => now()->subDay()->toIso8601String(), 'recurrence' => 'weekly'])->assertCreated()->json('id');
        $this->getJson('/app-api/reports')->assertJsonPath('tasks.overdue', 1);
        $this->artisan('leadflow:reminders')->expectsOutput('Reminders: 1');
        $this->artisan('leadflow:reminders')->expectsOutput('Reminders: 0');
        Notification::assertSentTimes(TaskReminder::class, 1);
        $this->actingAs($user)->getJson('/app-api/notifications')->assertJsonPath('unread', 1);
        $this->putJson("/app-api/tasks/$id", ['status' => 'completed'])->assertOk();
        Tenant::set($org);
        $this->assertSame(2, Task::count());
        $next = Task::where('status', 'open')->first();
        $this->assertSame('weekly', $next->recurrence);
        $this->assertTrue($next->due_at->isSameDay(now()->addDays(6)));
    }

    public function test_csv_import_reports_every_row_and_export_blocks_formulas(): void
    {
        $this->signUp();
        $this->lead(['name' => 'Existing', 'email' => 'dup@x.com']);
        $csv = "Name,Email,Company,Source\nOne,one@x.com,Hill,referral\nTwo,not-an-email,,\n,three@x.com,,\nFour,dup@x.com,,\n=HYPERLINK(1),five@x.com,,\n";
        $preview = $this->post('/app-api/imports', ['entity' => 'lead', 'file' => UploadedFile::fake()->createWithContent('leads.csv', $csv)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('total', 5)->assertJsonPath('mapping.email', 1)->json();
        $result = $this->postJson("/app-api/imports/{$preview['id']}/run", ['mapping' => $preview['mapping'], 'duplicates' => 'skip'])->assertOk()->json();
        $this->assertSame([2, 0, 1, 2], [$result['created'], $result['updated'], $result['skipped'], $result['failed']]);
        $this->assertSame([3, 4, 5], array_column($result['problems'], 'row'));
        $this->postJson("/app-api/imports/{$preview['id']}/run", ['mapping' => $preview['mapping'], 'duplicates' => 'skip'])->assertStatus(422);
        $this->assertStringContainsString('not-an-email', $this->get("/app-api/imports/{$preview['id']}/errors.csv")->getContent());
        $export = $this->get('/app-api/export/leads')->assertOk()->getContent();
        $this->assertStringContainsString("'=HYPERLINK(1)", $export);
        $this->assertStringNotContainsString('Existing', $this->get('/app-api/export/leads?source=referral')->getContent());
    }

    public function test_custom_fields_tags_filters_and_bad_links(): void
    {
        $this->signUp();
        $this->postJson('/app-api/custom-fields', ['entity' => 'lead', 'label' => 'Budget band', 'type' => 'dropdown', 'options' => ['low', 'high']])->assertCreated()->assertJsonPath('key', 'budget_band');
        $this->postJson('/app-api/leads', ['name' => 'x', 'custom' => ['budget_band' => 'medium']])->assertStatus(422);
        $id = $this->lead(['custom' => ['budget_band' => 'high', 'not_defined' => 'ignored']]);
        $this->getJson("/app-api/leads/$id")->assertJsonPath('record.custom', ['budget_band' => 'high']);
        $this->putJson("/app-api/leads/$id/tags", ['tags' => ['hot', 'hot', 'vip']])->assertOk();
        $this->getJson('/app-api/leads?tag=vip')->assertJsonPath('total', 1)->assertJsonPath('data.0.tags', ['hot', 'vip']);
        $this->getJson('/app-api/leads?q=%25')->assertJsonPath('total', 0);
        $this->postJson('/app-api/leads', ['name' => 'x', 'website' => 'javascript:alert(1)'])->assertStatus(422);
        $this->postJson('/app-api/filters', ['entity' => 'lead', 'name' => 'Hot', 'query' => ['tag' => 'hot']])->assertCreated();
        $this->getJson('/app-api/filters?entity=lead')->assertJsonCount(1);
        $this->get('/')->assertHeader('Content-Security-Policy');
    }
}
