<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Not tenant scoped: always queried with an explicit organization or user. */
class ApiToken extends Model
{
    protected $table = 'api_tokens';

    protected $guarded = ['id'];
    protected $hidden = ['token_hash'];
}
