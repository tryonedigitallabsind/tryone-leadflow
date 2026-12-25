<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\LeadActions;
use App\Services\Timeline;
use App\Support\Access;
use Illuminate\Http\Request;

class LeadController
{
    public function duplicates(int $id) { return LeadActions::duplicates(Lead::findOrFail($id)); }

    public function archive(Request $request, int $id)
    {
        Access::require('sales');
        $lead = Lead::findOrFail($id);
        Access::edit($lead);
        abort_if($lead->merged_into_id, 422, 'A merged lead stays archived.');
        $archive = $request->boolean('archived', true);
        $lead->forceFill(['archived_at' => $archive ? now() : null])->save();
        Timeline::add('lead', $lead->id, 'archive', $archive ? 'Lead archived' : 'Lead restored');

        return $lead;
    }

    public function merge(Request $request, int $id)
    {
        Access::require('manager');
        $data = $request->validate(['lead_id' => ['required', 'integer']]);

        return LeadActions::merge(Lead::findOrFail($id), Lead::findOrFail($data['lead_id']));
    }

    public function convert(Request $request, int $id)
    {
        Access::require('sales');
        $lead = Lead::findOrFail($id);
        Access::edit($lead);
        abort_if($lead->archived_at, 422, 'Restore the lead before converting it.');
        $data = $request->validate([
            'create_deal' => ['boolean'], 'title' => ['nullable', 'string', 'max:255'],
            'value' => ['nullable', 'numeric', 'min:0'], 'stage_id' => ['nullable', 'integer'],
        ]);

        return LeadActions::convert($lead, ($data['create_deal'] ?? true) ? $data : null);
    }
}
