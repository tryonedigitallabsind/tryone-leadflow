<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** Every read and write is limited to the current organization. */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query) {
            $query->where($query->getModel()->getTable().'.organization_id', Tenant::id() ?? 0);
        });
        static::creating(function ($model) {
            $model->organization_id = Tenant::id() ?? throw new LogicException('No organization selected.');
        });
        static::updating(function ($model) {
            if ($model->isDirty('organization_id')) {
                throw new LogicException('Records cannot move between organizations.');
            }
        });
    }
}
