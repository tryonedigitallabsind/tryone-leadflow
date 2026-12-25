<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Not tenant scoped: always queried with an explicit organization or user. */
class Organization extends Model
{
    protected $table = 'organizations';

    protected $guarded = ['id'];
}
