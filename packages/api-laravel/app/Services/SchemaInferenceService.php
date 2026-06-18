<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DynamicValidator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SchemaInferenceService
{
    private const API_URL = 'https://api.groq.com/openai/v1/chat/completions';

    public function infer(string $description, string $sector = 'general'): array
    {
        if (!config('services.groq.key')) {
            return $this->mockSchema($description);
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . config('services.groq.key'),
            'Content-Type'  => 'application/json',
        ])->timeout(30)->post(self::API_URL, [
            'model'      => config('services.groq.model'),
            'max_tokens' => 1024,
            'messages'   => [
                ['role' => 'system', 'content' => $this->systemPrompt($sector)],
                ['role' => 'user',   'content' => $description],
            ],
            'tools'       => [$this->schemaTool()],
            'tool_choice' => 'required',
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Groq API error: ' . $response->status());
        }

        $rawArgs = $response->json('choices.0.message.tool_calls.0.function.arguments');

        if (!$rawArgs) {
            throw new RuntimeException('No tool call in Groq response.');
        }

        return $this->sanitizeSchema(json_decode($rawArgs, true) ?? []);
    }

    private function sanitizeSchema(array $input): array
    {
        $input['slug'] = preg_replace('/[^a-z0-9-]/', '-', strtolower($input['slug'] ?? 'entity'));
        $input['slug'] = trim(preg_replace('/-+/', '-', $input['slug']), '-') ?: 'entity';
        $input['display_name'] = mb_substr(strip_tags($input['display_name'] ?? 'Entity'), 0, 255);

        foreach ($input['schema_definition'] as &$field) {
            $field['name'] = preg_replace('/[^a-z0-9_]/', '_', strtolower($field['name'] ?? 'field'));

            if (!in_array($field['type'], DynamicValidator::FIELD_TYPES, strict: true)) {
                $field['type'] = 'string';
            }
            if ($field['type'] === 'select' && empty($field['options'])) {
                $field['type'] = 'string';
            }
            if (isset($field['options'])) {
                $field['options'] = array_values(array_slice(
                    array_map(fn ($o) => mb_substr((string) $o, 0, 100), $field['options']),
                    0, 50
                ));
            }
        }

        $rels = array_filter(
            $input['relationships'] ?? [],
            fn ($r) => in_array($r['type'] ?? '', ['hasMany', 'belongsTo', 'belongsToMany'], strict: true)
        );
        $input['relationships'] = array_values(array_map(function (array $r) {
            if (isset($r['via']) && $r['via'] !== 'pivot') {
                unset($r['via']);
            }
            return $r;
        }, $rels));

        $existingNames = array_column($input['schema_definition'], 'name');
        $suggestions   = [];
        foreach ($input['suggestions'] ?? [] as $s) {
            $name = preg_replace('/[^a-z0-9_]/', '_', strtolower($s['name'] ?? ''));
            if (!$name || !in_array($s['type'] ?? '', DynamicValidator::FIELD_TYPES, strict: true)) {
                continue;
            }
            if (in_array($name, $existingNames, strict: true)) {
                continue;
            }
            $suggestions[] = [
                'name'   => $name,
                'type'   => $s['type'],
                'label'  => mb_substr(strip_tags($s['label'] ?? $name), 0, 100),
                'reason' => mb_substr(strip_tags($s['reason'] ?? ''), 0, 200),
            ];
            $existingNames[] = $name;
        }
        $input['suggestions'] = array_values(array_slice($suggestions, 0, 4));

        return $input;
    }

    private function systemPrompt(string $sector): string
    {
        return <<<PROMPT
        You are a data architect for MorphoSkene, a multitenant management platform.
        Your task: infer a complete entity schema from the user's description.

        Context: tenant sector is "{$sector}".

        Rules:
        - snake_case for all field names (e.g. full_name, birth_date, risk_level)
        - Choose the most semantically precise type for each field
        - Use 'select' only when the set of options is finite and known; include all options
        - Use 'longtext' for notes, descriptions, or open free-form text
        - Use 'date' for calendar dates (not datetime)
        - Use 'boolean' for yes/no flags
        - Mark 'required: true' only for fields that are truly essential identifiers
        - Suggest relationships only when clearly implied by the description
        - For relationships, use 'hasMany' (parent→children), 'belongsTo' (child→parent), or 'belongsToMany'
        - Use 'belongsToMany' with via:"pivot" for true many-to-many where pivot attributes matter
          (e.g. doctor↔patient with assignment date/role, student↔course with grade, employee↔project with start date)
        - Use 'belongsToMany' WITHOUT via for simple tagging/labelling with no pivot attributes
        - 'slug' must be lowercase English, hyphens allowed (e.g. 'clinical-notes', 'patients')
        - 'display_name' should match the language of the description

        Additionally, populate 'suggestions' with 2-4 fields that are commonly useful for this type
        of entity but were NOT explicitly mentioned. Each suggestion needs: name (snake_case),
        type, label (human-readable, same language as description), reason (1 sentence why useful).
        PROMPT;
    }

    private function mockSchema(string $description): array
    {
        $lower = strtolower($description);

        foreach (self::MOCK_PRESETS as $keywords => $preset) {
            foreach (explode('|', $keywords) as $kw) {
                if (str_contains($lower, $kw)) {
                    return $preset;
                }
            }
        }

        return self::MOCK_PRESETS['_default'];
    }

    private const MOCK_PRESETS = [
        'paciente|patient' => [
            'display_name'      => 'Pacientes',
            'slug'              => 'pacientes',
            'schema_definition' => [
                ['name' => 'nombre_completo',  'type' => 'string',   'required' => true],
                ['name' => 'fecha_nacimiento', 'type' => 'date',     'required' => true],
                ['name' => 'sexo',             'type' => 'select',   'required' => false, 'options' => ['masculino', 'femenino', 'otro']],
                ['name' => 'dni',              'type' => 'string',   'required' => false],
                ['name' => 'email',            'type' => 'email',    'required' => false],
                ['name' => 'telefono',         'type' => 'string',   'required' => false],
                ['name' => 'estado',           'type' => 'select',   'required' => false, 'options' => ['activo', 'inactivo', 'alta']],
                ['name' => 'notas',            'type' => 'longtext', 'required' => false],
            ],
            'relationships' => [],
            'suggestions'   => [
                ['name' => 'contacto_emergencia', 'type' => 'string',  'label' => 'Contacto de emergencia', 'reason' => 'Útil para notificar a familiares en situaciones críticas.'],
                ['name' => 'numero_seguro',       'type' => 'string',  'label' => 'Número de seguro médico', 'reason' => 'Necesario para facturación y trámites con aseguradoras.'],
                ['name' => 'consentimiento',      'type' => 'boolean', 'label' => 'Consentimiento firmado',  'reason' => 'Registro legal del consentimiento informado del paciente.'],
                ['name' => 'mutua',               'type' => 'string',  'label' => 'Mutua / Aseguradora',    'reason' => 'Identifica la cobertura sanitaria del paciente.'],
            ],
        ],
        'historial|historia|expediente|clinico' => [
            'display_name'      => 'Historiales Clínicos',
            'slug'              => 'historiales',
            'schema_definition' => [
                ['name' => 'fecha',            'type' => 'date',     'required' => true],
                ['name' => 'motivo_consulta',  'type' => 'string',   'required' => true],
                ['name' => 'diagnostico',      'type' => 'longtext', 'required' => false],
                ['name' => 'tratamiento',      'type' => 'longtext', 'required' => false],
                ['name' => 'medicacion',       'type' => 'longtext', 'required' => false],
                ['name' => 'proxima_revision', 'type' => 'date',     'required' => false],
                ['name' => 'observaciones',    'type' => 'longtext', 'required' => false],
            ],
            'relationships' => [
                ['type' => 'belongsTo', 'target' => 'pacientes'],
            ],
        ],
        'cita|appointment' => [
            'display_name'      => 'Citas',
            'slug'              => 'citas',
            'schema_definition' => [
                ['name' => 'fecha',            'type' => 'date',     'required' => true],
                ['name' => 'hora',             'type' => 'string',   'required' => true],
                ['name' => 'tipo',             'type' => 'select',   'required' => true, 'options' => ['consulta', 'revisión', 'urgencia', 'seguimiento']],
                ['name' => 'estado',           'type' => 'select',   'required' => true, 'options' => ['pendiente', 'confirmada', 'realizada', 'cancelada']],
                ['name' => 'duracion_minutos', 'type' => 'integer',  'required' => false],
                ['name' => 'motivo',           'type' => 'string',   'required' => false],
                ['name' => 'notas',            'type' => 'longtext', 'required' => false],
            ],
            'relationships' => [
                ['type' => 'belongsTo', 'target' => 'pacientes'],
            ],
        ],
        'factura|pago|cobro|presupuesto' => [
            'display_name'      => 'Facturas',
            'slug'              => 'facturas',
            'schema_definition' => [
                ['name' => 'numero',           'type' => 'string',   'required' => true],
                ['name' => 'fecha',            'type' => 'date',     'required' => true],
                ['name' => 'concepto',         'type' => 'string',   'required' => true],
                ['name' => 'importe',          'type' => 'decimal',  'required' => true],
                ['name' => 'estado',           'type' => 'select',   'required' => true, 'options' => ['pendiente', 'pagada', 'cancelada']],
                ['name' => 'metodo_pago',      'type' => 'select',   'required' => false, 'options' => ['efectivo', 'tarjeta', 'transferencia']],
                ['name' => 'notas',            'type' => 'longtext', 'required' => false],
            ],
            'relationships' => [
                ['type' => 'belongsTo', 'target' => 'pacientes'],
            ],
        ],
        'producto|inventario|stock|material' => [
            'display_name'      => 'Productos',
            'slug'              => 'productos',
            'schema_definition' => [
                ['name' => 'nombre',           'type' => 'string',   'required' => true],
                ['name' => 'referencia',       'type' => 'string',   'required' => false],
                ['name' => 'categoria',        'type' => 'select',   'required' => false, 'options' => ['medicamento', 'material', 'equipamiento', 'otro']],
                ['name' => 'stock',            'type' => 'integer',  'required' => true],
                ['name' => 'stock_minimo',     'type' => 'integer',  'required' => false],
                ['name' => 'precio',           'type' => 'decimal',  'required' => false],
                ['name' => 'activo',           'type' => 'boolean',  'required' => false],
            ],
            'relationships' => [],
        ],
        'empleado|profesional|terapeuta|medico|doctor|staff' => [
            'display_name'      => 'Empleados',
            'slug'              => 'empleados',
            'schema_definition' => [
                ['name' => 'nombre_completo',  'type' => 'string',   'required' => true],
                ['name' => 'especialidad',     'type' => 'string',   'required' => false],
                ['name' => 'email',            'type' => 'email',    'required' => true],
                ['name' => 'telefono',         'type' => 'string',   'required' => false],
                ['name' => 'tipo_contrato',    'type' => 'select',   'required' => false, 'options' => ['fijo', 'parcial', 'autonomo', 'practicas']],
                ['name' => 'fecha_alta',       'type' => 'date',     'required' => false],
                ['name' => 'activo',           'type' => 'boolean',  'required' => false],
            ],
            'relationships' => [
                // Doctor↔Patient is a true N:M with pivot attributes (assignment date, primary doctor flag)
                ['type' => 'belongsToMany', 'target' => 'pacientes', 'via' => 'pivot'],
            ],
        ],
        '_default' => [
            'display_name'      => 'Registros',
            'slug'              => 'registros',
            'schema_definition' => [
                ['name' => 'nombre',           'type' => 'string',   'required' => true],
                ['name' => 'descripcion',      'type' => 'longtext', 'required' => false],
                ['name' => 'fecha',            'type' => 'date',     'required' => false],
                ['name' => 'estado',           'type' => 'select',   'required' => false, 'options' => ['activo', 'inactivo', 'pendiente']],
                ['name' => 'valor',            'type' => 'decimal',  'required' => false],
                ['name' => 'activo',           'type' => 'boolean',  'required' => false],
            ],
            'relationships' => [],
        ],
    ];

    private function schemaTool(): array
    {
        return [
            'type'     => 'function',
            'function' => [
            'name'        => 'define_entity_schema',
            'description' => 'Define a complete data entity schema from a natural language description',
            'parameters'  => [
                'type'       => 'object',
                'required'   => ['display_name', 'slug', 'schema_definition'],
                'properties' => [
                    'display_name' => [
                        'type'        => 'string',
                        'description' => 'Human-readable entity name (e.g. "Pacientes", "Inventory Items")',
                    ],
                    'slug' => [
                        'type'        => 'string',
                        'description' => 'URL-safe English identifier, lowercase alphanumeric and hyphens',
                    ],
                    'schema_definition' => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'required'   => ['name', 'type'],
                            'properties' => [
                                'name'     => ['type' => 'string'],
                                'type'     => ['type' => 'string', 'enum' => DynamicValidator::FIELD_TYPES],
                                'required' => ['type' => 'boolean'],
                                'options'  => ['type' => 'array', 'items' => ['type' => 'string']],
                            ],
                        ],
                    ],
                    'relationships' => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'required'   => ['type', 'target'],
                            'properties' => [
                                'type'   => ['type' => 'string', 'enum' => ['hasMany', 'belongsTo', 'belongsToMany']],
                                'target' => ['type' => 'string', 'description' => 'Slug of the related entity'],
                                'via'    => [
                                    'type'        => 'string',
                                    'enum'        => ['pivot'],
                                    'description' => 'Use "pivot" for belongsToMany with pivot attributes (assignment date, role, grade, etc.)',
                                ],
                            ],
                        ],
                    ],
                    'suggestions' => [
                        'type'        => 'array',
                        'description' => 'Fields commonly useful for this entity type but NOT explicitly mentioned. Max 4.',
                        'items'       => [
                            'type'       => 'object',
                            'required'   => ['name', 'type', 'label', 'reason'],
                            'properties' => [
                                'name'   => ['type' => 'string', 'description' => 'snake_case field name'],
                                'type'   => ['type' => 'string', 'enum' => DynamicValidator::FIELD_TYPES],
                                'label'  => ['type' => 'string', 'description' => 'Human-readable name in the user description language'],
                                'reason' => ['type' => 'string', 'description' => '1 sentence: why this field is useful'],
                            ],
                        ],
                    ],
                ],
            ],
            ], // end function
        ];
    }
}
