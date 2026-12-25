<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use BelongsToOrganization;

    protected $table = 'tasks';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['due_at'=>'datetime','remind_at'=>'datetime','reminded_at'=>'datetime','completed_at'=>'datetime']; }
}
