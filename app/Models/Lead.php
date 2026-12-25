<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use BelongsToOrganization;

    protected $table = 'leads';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['custom'=>'array','score_detail'=>'array','archived_at'=>'datetime','converted_at'=>'datetime','estimated_value'=>'float']; }
}
