<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PipelineStage extends Model
{
    use BelongsToOrganization;

    protected $table = 'pipeline_stages';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['probability'=>'integer','position'=>'integer']; }
    public function pipeline() { return $this->belongsTo(Pipeline::class); }
}
