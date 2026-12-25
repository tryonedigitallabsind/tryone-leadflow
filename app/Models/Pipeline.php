<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pipeline extends Model
{
    use BelongsToOrganization;

    protected $table = 'pipelines';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['is_default'=>'boolean']; }
    public function stages() { return $this->hasMany(PipelineStage::class)->orderBy('position'); }
}
