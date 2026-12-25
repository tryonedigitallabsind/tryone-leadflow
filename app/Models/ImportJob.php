<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportJob extends Model
{
    use BelongsToOrganization;

    protected $table = 'import_jobs';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['problems'=>'array']; }
    protected $hidden = ['content'];
}
