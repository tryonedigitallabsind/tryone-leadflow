<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    use BelongsToOrganization;

    protected $table = 'activities';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];
}
