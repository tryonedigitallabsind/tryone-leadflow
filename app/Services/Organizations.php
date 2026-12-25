<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\ScoringRule;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

class Organizations
{
    public static function create(User $user, string $name, string $timezone = 'Asia/Kolkata'): Organization
    {
        return DB::transaction(function () use ($user, $name, $timezone) {
            $org = Organization::create(['name' => $name, 'timezone' => $timezone]);
            OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'admin']);
            Tenant::run($org->id, function () {
                self::pipeline('Sales pipeline', true);
                foreach (config('leadflow.scoring') as [$label, $field, $operator, $value, $points]) {
                    ScoringRule::create(compact('label', 'field', 'operator', 'value', 'points'));
                }
            });
            $user->forceFill(['current_organization_id' => $org->id])->save();

            return $org;
        });
    }

    public static function pipeline(string $name, bool $default = false): Pipeline
    {
        $pipeline = Pipeline::create(['name' => $name, 'is_default' => $default]);
        foreach (config('leadflow.stages') as $position => [$stage, $probability, $type]) {
            PipelineStage::create(['pipeline_id' => $pipeline->id, 'name' => $stage, 'position' => $position, 'probability' => $probability, 'type' => $type]);
        }

        return $pipeline;
    }
}
