<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Not tenant scoped: always queried with an explicit organization or user. */
class Role extends Model
{
    protected $table = 'roles';

    protected $guarded = ['id'];
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $timestamps = false;
}
