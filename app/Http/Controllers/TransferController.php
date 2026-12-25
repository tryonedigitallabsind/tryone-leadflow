<?php

namespace App\Http\Controllers;

use App\Models\ImportJob;
use App\Services\Csv;
use App\Services\Import;
use App\Services\Timeline;
use App\Support\Access;
use App\Support\Entities;
use Illuminate\Http\Request;

/** CSV import and export. Both need a manager or admin. */
class TransferController
{
    public function history()
    {
        Access::require('manager');

        return ImportJob::where('status', 'done')->orderByDesc('id')->limit(50)->get()->makeHidden('problems');
    }

    public function preview(Request $request)
    {
        Access::require('manager');
        $data = $request->validate([
            'entity' => ['required', 'in:lead,contact,company'],
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
        ]);
        $content = $data['file']->get();
        [$header, $rows] = Csv::parse($content);
        abort_if(! $rows, 422, 'The file has a header but no rows.');
        // Abandoned previews are not kept.
        ImportJob::where('status', 'preview')->where('created_at', '<', now()->subDay())->delete();
        $job = ImportJob::create(['user_id' => auth()->id(), 'entity' => $data['entity'],
            'filename' => mb_substr($data['file']->getClientOriginalName(), 0, 200),
            'content' => mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'Windows-1252'),
            'total' => count($rows)]);

        return response()->json([
            'id' => $job->id, 'header' => $header, 'total' => count($rows), 'sample' => array_values(array_slice($rows, 0, 5)),
            'fields' => Import::FIELDS[$data['entity']], 'mapping' => (object) Import::guess($data['entity'], $header),
        ], 201);
    }

    public function run(Request $request, int $id)
    {
        Access::require('manager');
        $data = $request->validate(['mapping' => ['required', 'array'], 'mapping.*' => ['nullable', 'integer', 'min:0'], 'duplicates' => ['required', 'in:skip,update,create']]);

        return Import::run(ImportJob::findOrFail($id), $data['mapping'], $data['duplicates']);
    }

    public function errors(int $id)
    {
        Access::require('manager');
        $job = ImportJob::findOrFail($id);
        $csv = Csv::line(['row', 'result', 'reason', 'original values']);
        foreach ($job->problems ?? [] as $p) {
            $csv .= Csv::line([$p['row'], $p['result'], $p['reason'], ...$p['data']]);
        }

        return $this->download($csv, 'import-'.$job->id.'-report.csv');
    }

    public function export(Request $request, string $entity)
    {
        Access::require('manager');
        $type = Entities::SUBJECTS[$entity];
        $columns = Entities::EXPORT[$type];
        $csv = Csv::line($columns);
        foreach (Entities::query($type, $request->query())->orderBy('id')->lazy(500) as $record) {
            $csv .= Csv::line(array_map(fn ($c) => $record->$c instanceof \DateTimeInterface ? $record->$c->format('Y-m-d H:i:s') : $record->$c, $columns));
        }
        Timeline::audit('export.'.$type, json_encode($request->query()));

        return $this->download($csv, $entity.'-'.now()->format('Ymd-His').'.csv');
    }

    private function download(string $csv, string $name)
    {
        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'no-store']);
    }
}
