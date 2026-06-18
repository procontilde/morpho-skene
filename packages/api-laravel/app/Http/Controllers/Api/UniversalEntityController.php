<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Support\ClaveGenerator;
use App\Support\DynamicValidator;
use App\Support\RelationshipResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UniversalEntityController extends Controller
{
    public function index(string $entitySlug): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();

        return response()->json(
            VirtualData::where('virtual_entity_id', $entity->id)->paginate(15)
        );
    }

    public function store(string $entitySlug, Request $request): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();

        $validated = $request->validate(
            DynamicValidator::rulesFromSchema($entity->schema_definition)
        );

        $content = $request->only(array_keys($validated));

        $data = VirtualData::create([
            'virtual_entity_id' => $entity->id,
            'clave'             => $this->resolveClave($entity, $request, $content),
            'content'           => $content,
        ]);

        return response()->json([
            'message' => "Data stored in {$entity->display_name}",
            'id'      => $data->id,
            'clave'   => $data->clave,
            'content' => $data->content,
        ], 201);
    }

    /**
     * Candidate syllabic keys for a surname string, plus any existing family
     * code (a record in this module that already shares those surnames).
     */
    public function claveOptions(string $entitySlug, Request $request): JsonResponse
    {
        $entity    = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $apellidos = (string) $request->query('apellidos', '');

        $options = ClaveGenerator::silabicOptions($apellidos);

        $apellidoField = $this->apellidosField($entity);
        $familyClave   = null;

        if ($apellidoField && trim($apellidos) !== '') {
            $needle = $this->normalize($apellidos);
            $familyClave = VirtualData::where('virtual_entity_id', $entity->id)
                ->whereNotNull('clave')
                ->get(['clave', 'content'])
                ->first(fn ($r) => $this->normalize((string) ($r->content[$apellidoField] ?? '')) === $needle)
                ?->clave;
        }

        return response()->json([
            'options'      => $options,
            'family_clave' => $familyClave,
        ]);
    }

    /**
     * Pick the record key. Numeric sequential by default; a sanitised syllabic
     * code only when the workspace is authorised, in syllabic mode, and the
     * module carries a surname field.
     */
    private function resolveClave(VirtualEntity $entity, Request $request, array $content): string
    {
        $settings   = app('current_workspace')->settings ?? [];
        $authorised = (bool) ($settings['silabic_key_authorized'] ?? false);
        $mode       = $settings['key_mode'] ?? 'numeric';

        if ($authorised && $mode === 'silabic' && $this->apellidosField($entity)) {
            $chosen = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('clave', '')));
            if ($chosen !== '') {
                return mb_substr($chosen, 0, 20);
            }
            // No explicit choice: fall back to the first generated option.
            $field   = $this->apellidosField($entity);
            $options = ClaveGenerator::silabicOptions((string) ($content[$field] ?? ''));
            if (! empty($options)) {
                return $options[0];
            }
        }

        return ClaveGenerator::nextNumeric($entity);
    }

    /** Name of the surname field in this module's schema, if any. */
    private function apellidosField(VirtualEntity $entity): ?string
    {
        foreach ($entity->schema_definition as $field) {
            if (preg_match('/apellid|surname|last_?name/i', $field['name'] ?? '')) {
                return $field['name'];
            }
        }

        return null;
    }

    private function normalize(string $s): string
    {
        return preg_replace('/\s+/', ' ', trim(mb_strtolower($s)));
    }

    public function show(string $entitySlug, string $id, Request $request): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $record = VirtualData::where('virtual_entity_id', $entity->id)->findOrFail($id);

        if (!$request->filled('include')) {
            return response()->json($record);
        }

        $includes = array_slice(array_filter(explode(',', $request->query('include'))), 0, 5);
        $result   = $record->toArray();
        $result['_relations'] = RelationshipResolver::resolve($entity, $record, $includes);

        return response()->json($result);
    }

    public function update(string $entitySlug, string $id, Request $request): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $record = VirtualData::where('virtual_entity_id', $entity->id)->findOrFail($id);

        $validated = $request->validate(
            DynamicValidator::rulesFromSchema($entity->schema_definition, partial: true)
        );

        $record->update([
            'content' => array_merge($record->content ?? [], $validated),
        ]);

        return response()->json($record->fresh());
    }

    public function destroy(string $entitySlug, string $id): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $record = VirtualData::where('virtual_entity_id', $entity->id)->findOrFail($id);

        $record->delete();

        return response()->json(null, 204);
    }

    public function export(string $entitySlug, Request $request): StreamedResponse
    {
        $entity  = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $format  = strtolower($request->query('format', 'csv'));

        abort_if($format !== 'csv', 400, 'Only csv format is supported.');

        // schema_definition is a flat array of {name,type,...} field descriptors.
        $fields  = collect($entity->schema_definition)->pluck('name')->filter()->values()->toArray();
        $columns = array_merge(['clave', 'created_at'], $fields);

        return response()->streamDownload(function () use ($entity, $columns, $fields): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $columns);

            VirtualData::where('virtual_entity_id', $entity->id)
                ->orderBy('created_at')
                ->chunk(500, function ($records) use ($handle, $fields): void {
                    foreach ($records as $record) {
                        $row = [$record->clave ?? $record->id, $record->created_at];
                        foreach ($fields as $field) {
                            $row[] = $this->csvCell($record->content[$field] ?? '');
                        }
                        fputcsv($handle, $row);
                    }
                });

            fclose($handle);
        }, "{$entity->slug}-export.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralise CSV / formula injection (M1). A cell whose first character is a
     * formula trigger (= + - @ tab CR) is executed by Excel/Sheets/LibreOffice when
     * the export is opened. Prefixing with a single quote forces text rendering.
     * Arrays (e.g. pivot/multi-value fields) are JSON-encoded first.
     */
    private function csvCell(mixed $value): string
    {
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $value = (string) ($value ?? '');

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'" . $value;
        }

        return $value;
    }
}
