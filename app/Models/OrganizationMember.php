<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Not tenant scoped: always queried with an explicit organization or user. */
class OrganizationMember extends Model
{
    protected $table = 'organization_members';

    protected $guarded = ['id'];
    public function user() { return $this->belongsTo(User::class); }
}
