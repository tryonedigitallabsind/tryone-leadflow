<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\CustomField;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\ScoringRule;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\Invited;
use App\Services\Scoring;
use App\Services\Timeline;
use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController
{
    public function organization() { return Organization::find(Tenant::id()); }

    public function updateOrganization(Request $request)
    {
        Access::require('admin');
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'timezone' => ['required', 'timezone'], 'currency' => ['required', 'alpha', 'size:3']]);
        $org = Organization::find(Tenant::id());
        $org->update(['name' => $data['name'], 'timezone' => $data['timezone'], 'currency' => strtoupper($data['currency'])]);
        Timeline::audit('organization.updated', $data['name']);

        return $org;
    }

    public function roles() { return Role::orderByDesc('level')->get(); }

    /** Everyone in the organization can see who their colleagues are (needed to assign records). */
    public function members()
    {
        return OrganizationMember::with('user')->where('organization_id', Tenant::id())->orderBy('id')->get()
            ->map(fn ($m) => ['id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user->name, 'email' => $m->user->email, 'role' => $m->role]);
    }

    public function updateMember(Request $request, int $id)
    {
        Access::require('admin');
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(Access::LEVELS))]]);
        DB::transaction(function () use ($id, $data) {
            $member = OrganizationMember::where('organization_id', Tenant::id())->findOrFail($id);
            $this->keepAnAdmin($member, $data['role']);
            $member->update(['role' => $data['role']]);
            Timeline::audit('member.role', $member->user->email.' → '.$data['role']);
        });

        return ['ok' => true];
    }

    public function removeMember(int $id)
    {
        Access::require('admin');
        DB::transaction(function () use ($id) {
            $member = OrganizationMember::where('organization_id', Tenant::id())->findOrFail($id);
            $this->keepAnAdmin($member, null);
            ApiToken::where('organization_id', Tenant::id())->where('user_id', $member->user_id)->delete();
            foreach (['leads', 'contacts', 'companies', 'deals', 'tasks'] as $table) {
                DB::table($table)->where('organization_id', Tenant::id())->where('owner_id', $member->user_id)->update(['owner_id' => null]);
            }
            Timeline::audit('member.removed', $member->user->email);
            $member->delete();
        });

        return ['ok' => true];
    }

    private function keepAnAdmin(OrganizationMember $member, ?string $newRole): void
    {
        if ($member->role === 'admin' && $newRole !== 'admin'
            && OrganizationMember::where('organization_id', Tenant::id())->where('role', 'admin')->count() < 2) {
            throw ValidationException::withMessages(['role' => 'An organization needs at least one admin.']);
        }
    }

    public function invitations()
    {
        Access::require('admin');

        return Invitation::orderByDesc('id')->get();
    }

    public function invite(Request $request)
    {
        Access::require('admin');
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::in(array_keys(Access::LEVELS))]]);
        $email = strtolower($data['email']);
        $existing = User::where('email', $email)->first();
        if ($existing && OrganizationMember::where('organization_id', Tenant::id())->where('user_id', $existing->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'That person is already a member.']);
        }
        $token = Str::random(48);
        Invitation::where('email', $email)->delete();
        Invitation::create(['email' => $email, 'role' => $data['role'], 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
        $link = url('/').'/#/invite/'.$token;
        $sent = true;
        try {
            Notification::route('mail', $email)->notify(new Invited(Organization::find(Tenant::id())->name, $link));
        } catch (\Throwable $e) {
            report($e);
            $sent = false;
        }
        Timeline::audit('member.invited', $email.' as '.$data['role']);

        // The link is returned once so an admin can share it when email is not set up.
        return response()->json(['link' => $link, 'emailed' => $sent && config('mail.default') !== 'log'], 201);
    }

    public function revoke(int $id)
    {
        Access::require('admin');
        Invitation::findOrFail($id)->delete();

        return ['ok' => true];
    }

    public function storeField(Request $request)
    {
        Access::require('manager');
        $data = $request->validate([
            'entity' => ['required', 'in:lead,contact,company,deal'], 'label' => ['required', 'string', 'max:60'],
            'type' => ['required', 'in:text,number,date,dropdown,multiselect,boolean'],
            'options' => ['array', 'max:50', 'required_if:type,dropdown', 'required_if:type,multiselect'], 'options.*' => ['string', 'max:100'],
        ]);
        $key = Str::limit(Str::slug($data['label'], '_'), 40, '') ?: 'field_'.Str::lower(Str::random(6));
        if (CustomField::where('entity', $data['entity'])->where('key', $key)->exists()) {
            throw ValidationException::withMessages(['label' => 'A field with that name already exists.']);
        }
        $data['options'] = array_values(array_unique($data['options'] ?? []));
        Timeline::audit('field.created', $data['entity'].'.'.$key);

        return response()->json(CustomField::create($data + ['key' => $key]), 201);
    }

    public function destroyField(int $id)
    {
        Access::require('manager');
        CustomField::findOrFail($id)->delete();

        return ['ok' => true];
    }

    public function scoring()
    {
        return ['rules' => ScoringRule::orderBy('id')->get(), 'fields' => Scoring::FIELDS, 'operators' => Scoring::OPERATORS];
    }

    public function saveRule(Request $request, ?int $id = null)
    {
        Access::require('manager');
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'], 'field' => ['required', Rule::in(Scoring::FIELDS)],
            'operator' => ['required', Rule::in(Scoring::OPERATORS)], 'value' => ['nullable', 'string', 'max:255'],
            'points' => ['required', 'integer', 'between:-100,100'], 'active' => ['boolean'],
        ]);
        $rule = $id ? ScoringRule::findOrFail($id) : new ScoringRule;
        $rule->fill($data)->save();
        $this->rescore();

        return $rule;
    }

    public function destroyRule(int $id)
    {
        Access::require('manager');
        ScoringRule::findOrFail($id)->delete();
        $this->rescore();

        return ['ok' => true];
    }

    private function rescore(): void
    {
        $rules = ScoringRule::where('active', true)->orderBy('id')->get();
        foreach (Lead::query()->lazyById(200) as $lead) {
            Scoring::apply($lead, $rules);
            $lead->timestamps = false;
            $lead->save();
        }
        Timeline::audit('scoring.changed');
    }

    public function tags() { return Tag::orderBy('name')->get(); }

    public function destroyTag(int $id)
    {
        Access::require('manager');
        Tag::findOrFail($id)->delete();

        return ['ok' => true];
    }

    public function tokens() { return ApiToken::where('organization_id', Tenant::id())->where('user_id', auth()->id())->orderByDesc('id')->get(); }

    public function createToken(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $token = 'lf_'.Str::random(48);
        ApiToken::create(['organization_id' => Tenant::id(), 'user_id' => auth()->id(), 'name' => $data['name'], 'token_hash' => hash('sha256', $token)]);
        Timeline::audit('token.created', $data['name']);

        return response()->json(['token' => $token], 201);
    }

    public function destroyToken(int $id)
    {
        ApiToken::where('organization_id', Tenant::id())->where('user_id', auth()->id())->findOrFail($id)->delete();

        return ['ok' => true];
    }

    public function audit()
    {
        Access::require('admin');

        return AuditLog::orderByDesc('id')->paginate(50);
    }
}
