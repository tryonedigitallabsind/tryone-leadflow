<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invitation extends Model
{
    use BelongsToOrganization;

    protected $table = 'invitations';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['expires_at'=>'datetime']; }
    protected $hidden = ['token_hash'];
}
