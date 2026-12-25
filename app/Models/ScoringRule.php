<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScoringRule extends Model
{
    use BelongsToOrganization;

    protected $table = 'scoring_rules';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['active'=>'boolean','points'=>'integer']; }
}
