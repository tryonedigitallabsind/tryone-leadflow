<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class Csv
{
    /** @return array{0: string[], 1: array<int, string[]>} header and rows keyed by their line number in the file */
    public static function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        if (str_contains($content, "\0")) {
            throw ValidationException::withMessages(['file' => 'This is not a text CSV file.']);
        }
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $header = fgetcsv($handle, null, ',', '"', '');
        if (! $header || $header === [null]) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        $rows = [];
        $line = 1;
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $line++;
            if ($row === [null] || trim(implode('', $row)) === '') {
                continue;
            }
            $rows[$line] = $row;
            if (count($rows) > config('leadflow.import_max_rows')) {
                throw ValidationException::withMessages(['file' => 'Import at most '.config('leadflow.import_max_rows').' rows at a time.']);
            }
        }
        fclose($handle);

        return [array_map(fn ($h) => trim((string) $h), $header), $rows];
    }

    /** A cell that a spreadsheet would run as a formula is prefixed with a quote. */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }

    public static function line(array $cells): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, array_map(self::safe(...), $cells), ',', '"', '');
        rewind($handle);

        return stream_get_contents($handle);
    }
}
