<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deal extends Model
{
    use BelongsToOrganization;

    protected $table = 'deals';

    // Controllers only pass validated input; organization_id is always set from the tenant.
    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array { return ['custom'=>'array','value'=>'float','probability'=>'integer','expected_close'=>'date:Y-m-d','closed_at'=>'datetime']; }
    public function stage() { return $this->belongsTo(PipelineStage::class, 'stage_id'); }

    public function company() { return $this->belongsTo(Company::class); }

    public function contact() { return $this->belongsTo(Contact::class); }
}
