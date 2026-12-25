<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToOrganization;

    protected $table = 'audit_logs';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['created_at'=>'datetime']; }
    public $timestamps = false;
}
