<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    use BelongsToOrganization;

    protected $table = 'contacts';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['custom'=>'array']; }
    public function company() { return $this->belongsTo(Company::class); }
}
