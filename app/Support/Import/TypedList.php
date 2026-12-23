<?php

namespace App\Support\Import;

use App\Models\Organization;
use App\Models\SuperAdmin\DataImport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Students or teachers that Super LMS AI prepared from what was written
 * (ImportAssistant), put where a file's lines go: an import of their own,
 * checked line by line and then shown on the Students / Teachers check screen
 * (App\Livewire\SuperAdmin\DataImport) — nobody is added until Import and a yes.
 */
class TypedList
{
    /** @param list<list<string>> $rows cells in ImportAssistant::headings($kind) order */
    public static function create(Organization $org, string $kind, array $rows, string $fileName = 'Written to Super LMS AI'): DataImport
    {
        $kind    = $kind === ImportFields::TEACHERS ? ImportFields::TEACHERS : ImportFields::STUDENTS;
        $columns = ImportAssistant::headings($kind);

        $import = DB::transaction(function () use ($org, $kind, $rows, $columns, $fileName) {
            $import = DataImport::create([
                'organization_id' => $org->id,
                'created_by'      => Auth::id(),
                'kind'            => $kind,
                'file_name'       => mb_substr($fileName, 0, 200),
                'columns'         => $columns,
                'mapping'         => ImportFields::guess($kind, $columns),
                'options'         => ['source' => 'ask', 'sheets' => [], 'left_out' => []],
            ]);

            $now = now();
            foreach (array_chunk(array_values($rows), 200, true) as $chunk) {
                DB::table('data_import_rows')->insert(array_map(fn ($cells, $i) => [
                    'data_import_id' => $import->id,
                    'row_no'         => $i + 1,
                    'sheet'          => 'Written',
                    'raw'            => Crypt::encryptString(json_encode(array_values($cells))),
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ], $chunk, array_keys($chunk)));
            }

            return $import;
        });

        (new ImportChecker($import))->checkAll();

        return $import;
    }
}
