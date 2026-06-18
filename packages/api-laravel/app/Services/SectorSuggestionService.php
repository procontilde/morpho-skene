<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DynamicValidator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SectorSuggestionService
{
    private const API_URL = 'https://api.groq.com/openai/v1/chat/completions';

    public function suggest(string $sector): array
    {
        if (!config('services.groq.key')) {
            return $this->mockSuggestions($sector);
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . config('services.groq.key'),
            'Content-Type'  => 'application/json',
        ])->timeout(30)->post(self::API_URL, [
            'model'      => config('services.groq.model'),
            'max_tokens' => 4096,
            'messages'   => [
                ['role' => 'system', 'content' => $this->systemPrompt()],
                ['role' => 'user',   'content' => "Sector: {$sector}"],
            ],
            'tools'       => [$this->suggestionTool()],
            'tool_choice' => 'required',
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Groq API error: ' . $response->status());
        }

        $rawArgs = $response->json('choices.0.message.tool_calls.0.function.arguments');

        if (!$rawArgs) {
            throw new RuntimeException('No tool call in Groq response.');
        }

        $args = json_decode($rawArgs, true) ?? [];

        return $this->sanitize($args['entities'] ?? []);
    }

    private function sanitize(array $entities): array
    {
        return array_values(array_slice(array_map(function (array $entity) {
            $entity['slug']         = preg_replace('/[^a-z0-9-]/', '-', strtolower($entity['slug'] ?? 'entidad'));
            $entity['slug']         = trim(preg_replace('/-+/', '-', $entity['slug']), '-') ?: 'entidad';
            $entity['display_name'] = mb_substr(strip_tags($entity['display_name'] ?? 'Entidad'), 0, 100);
            $entity['description']  = mb_substr(strip_tags($entity['description'] ?? ''), 0, 255);

            $entity['suggested_fields'] = array_values(array_slice(
                array_map(function (array $field) {
                    $field['name']  = preg_replace('/[^a-z0-9_]/', '_', strtolower($field['name'] ?? 'campo'));
                    $field['label'] = mb_substr(strip_tags($field['label'] ?? $field['name']), 0, 100);
                    if (!in_array($field['type'], DynamicValidator::FIELD_TYPES, strict: true)) {
                        $field['type'] = 'string';
                    }
                    if ($field['type'] === 'select' && empty($field['options'])) {
                        $field['type'] = 'string';
                    }
                    $field['required']        = (bool) ($field['required'] ?? false);
                    $field['default_checked'] = (bool) ($field['default_checked'] ?? true);
                    return $field;
                }, $entity['suggested_fields'] ?? []),
                0, 30
            ));

            $entity['relationship_questions'] = array_values(array_slice(
                array_map(function (array $q) {
                    return [
                        'id'       => preg_replace('/[^a-z0-9_]/', '_', strtolower($q['id'] ?? 'q')),
                        'question' => mb_substr(strip_tags($q['question'] ?? ''), 0, 255),
                        'yes_creates_relation' => $q['yes_creates_relation'] ?? null,
                        'yes_suggests_entity'  => $q['yes_suggests_entity'] ?? null,
                    ];
                }, $entity['relationship_questions'] ?? []),
                0, 5
            ));

            return $entity;
        }, $entities), 0, 8));
    }

    private function systemPrompt(): string
    {
        $types = implode(', ', DynamicValidator::FIELD_TYPES);

        return <<<PROMPT
        You are a database architect for MorphoSkene, a multitenant business management SaaS.
        Given a business sector, suggest the 2-5 most essential data entities to manage.

        Rules:
        - display_name and label fields MUST match the language the user writes in (Spanish → Spanish, English → English)
        - slug: lowercase English, hyphens only (e.g. "pacientes", "appointments")
        - field name: snake_case, lowercase English
        - field label: human-readable, in the user's language
        - valid field types: {$types}
        - default_checked: true for the 3-4 most essential fields per entity, false for optional ones
        - relationship_questions: max 3 per entity, plain yes/no questions, no jargon
        - yes_creates_relation: {type: hasMany|belongsTo|belongsToMany, target: entity_slug}
        - yes_suggests_entity: slug of a new entity to suggest creating
        - Suggest at most 8 entities total
        PROMPT;
    }

    private function suggestionTool(): array
    {
        $fieldTypes = DynamicValidator::FIELD_TYPES;

        return [
            'type'     => 'function',
            'function' => [
            'name'        => 'suggest_sector_entities',
            'description' => 'Suggest entities and fields for a business sector',
            'parameters'  => [
                'type'       => 'object',
                'required'   => ['entities'],
                'properties' => [
                    'entities' => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'required'   => ['display_name', 'slug', 'description', 'suggested_fields'],
                            'properties' => [
                                'display_name' => ['type' => 'string'],
                                'slug'         => ['type' => 'string'],
                                'description'  => ['type' => 'string'],
                                'suggested_fields' => [
                                    'type'  => 'array',
                                    'items' => [
                                        'type'       => 'object',
                                        'required'   => ['name', 'label', 'type', 'default_checked'],
                                        'properties' => [
                                            'name'            => ['type' => 'string'],
                                            'label'           => ['type' => 'string'],
                                            'type'            => ['type' => 'string', 'enum' => $fieldTypes],
                                            'required'        => ['type' => 'boolean'],
                                            'default_checked' => ['type' => 'boolean'],
                                            'options'         => ['type' => 'array', 'items' => ['type' => 'string']],
                                        ],
                                    ],
                                ],
                                'relationship_questions' => [
                                    'type'  => 'array',
                                    'items' => [
                                        'type'       => 'object',
                                        'required'   => ['id', 'question'],
                                        'properties' => [
                                            'id'       => ['type' => 'string'],
                                            'question' => ['type' => 'string'],
                                            'yes_creates_relation' => [
                                                'type'       => 'object',
                                                'properties' => [
                                                    'type'   => ['type' => 'string', 'enum' => ['hasMany', 'belongsTo', 'belongsToMany']],
                                                    'target' => ['type' => 'string'],
                                                ],
                                            ],
                                            'yes_suggests_entity' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            ], // end function
        ];
    }

    private function mockSuggestions(string $sector): array
    {
        $lower = strtolower($sector);

        foreach (self::SECTOR_PRESETS as $keywords => $entities) {
            foreach (explode('|', $keywords) as $kw) {
                if (str_contains($lower, $kw)) {
                    return $entities;
                }
            }
        }

        return self::SECTOR_PRESETS['_default'];
    }

    private const SECTOR_PRESETS = [
        'psicolog' => [
            [
                'display_name' => 'Pacientes',
                'slug'         => 'pacientes',
                'description'  => 'Personas atendidas en consulta',
                'suggested_fields' => [
                    ['name' => 'nombre_completo',  'label' => 'Nombre completo',   'type' => 'string',   'required' => true,  'default_checked' => true],
                    ['name' => 'fecha_nacimiento', 'label' => 'Fecha de nacimiento','type' => 'date',     'required' => false, 'default_checked' => true],
                    ['name' => 'email',            'label' => 'Email de contacto', 'type' => 'email',    'required' => false, 'default_checked' => true],
                    ['name' => 'telefono',         'label' => 'Teléfono',          'type' => 'string',   'required' => false, 'default_checked' => true],
                    ['name' => 'motivo_consulta',  'label' => 'Motivo de consulta','type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'nivel_riesgo',     'label' => 'Nivel de riesgo',   'type' => 'select',   'required' => false, 'default_checked' => false, 'options' => ['bajo', 'medio', 'alto']],
                    ['name' => 'nif',              'label' => 'NIF / DNI',         'type' => 'string',   'required' => false, 'default_checked' => false],
                    ['name' => 'activo',           'label' => '¿Paciente activo?', 'type' => 'boolean',  'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_sessions',  'question' => '¿Cada paciente tendrá sesiones registradas?',          'yes_creates_relation' => ['type' => 'hasMany',    'target' => 'sesiones']],
                    ['id' => 'has_history',   'question' => '¿Se lleva un historial clínico por paciente?',         'yes_creates_relation' => ['type' => 'hasMany',    'target' => 'historiales']],
                    ['id' => 'has_family',    'question' => '¿Se guardan datos de familiares o contactos?',         'yes_suggests_entity'  => 'familiares'],
                ],
            ],
            [
                'display_name' => 'Sesiones',
                'slug'         => 'sesiones',
                'description'  => 'Citas y sesiones terapéuticas',
                'suggested_fields' => [
                    ['name' => 'fecha',             'label' => 'Fecha',              'type' => 'date',     'required' => true,  'default_checked' => true],
                    ['name' => 'hora',              'label' => 'Hora',               'type' => 'string',   'required' => true,  'default_checked' => true],
                    ['name' => 'duracion_minutos',  'label' => 'Duración (min)',     'type' => 'integer',  'required' => false, 'default_checked' => true],
                    ['name' => 'tipo',              'label' => 'Tipo de sesión',     'type' => 'select',   'required' => true,  'default_checked' => true, 'options' => ['evaluación', 'terapia individual', 'terapia grupal', 'seguimiento']],
                    ['name' => 'estado',            'label' => 'Estado',             'type' => 'select',   'required' => true,  'default_checked' => true, 'options' => ['pendiente', 'realizada', 'cancelada']],
                    ['name' => 'notas',             'label' => 'Notas de sesión',    'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'coste',             'label' => 'Coste (€)',          'type' => 'decimal',  'required' => false, 'default_checked' => false],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_patient',     'question' => '¿La sesión está asociada a un paciente?',         'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'pacientes']],
                    ['id' => 'belongs_professional','question' => '¿La sesión la dirige un profesional específico?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'profesionales']],
                ],
            ],
            [
                'display_name' => 'Historiales',
                'slug'         => 'historiales',
                'description'  => 'Historial de seguimiento por persona',
                'suggested_fields' => [
                    ['name' => 'fecha',            'label' => 'Fecha del registro',  'type' => 'date',     'required' => true,  'default_checked' => true],
                    ['name' => 'motivo',           'label' => 'Motivo de consulta',  'type' => 'string',   'required' => true,  'default_checked' => true],
                    ['name' => 'diagnostico',      'label' => 'Diagnóstico',         'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'tratamiento',      'label' => 'Tratamiento',         'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'medicacion',       'label' => 'Medicación',          'type' => 'longtext', 'required' => false, 'default_checked' => false],
                    ['name' => 'proxima_revision', 'label' => 'Próxima revisión',    'type' => 'date',     'required' => false, 'default_checked' => false],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_patient', 'question' => '¿El historial pertenece a un paciente?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'pacientes']],
                ],
            ],
        ],
        'fisioter' => [
            [
                'display_name' => 'Pacientes',
                'slug'         => 'pacientes',
                'description'  => 'Personas atendidas en consulta',
                'suggested_fields' => [
                    ['name' => 'nombre_completo',  'label' => 'Nombre completo',    'type' => 'string',   'required' => true,  'default_checked' => true],
                    ['name' => 'fecha_nacimiento', 'label' => 'Fecha de nacimiento','type' => 'date',     'required' => false, 'default_checked' => true],
                    ['name' => 'email',            'label' => 'Email',              'type' => 'email',    'required' => false, 'default_checked' => true],
                    ['name' => 'telefono',         'label' => 'Teléfono',           'type' => 'string',   'required' => false, 'default_checked' => true],
                    ['name' => 'lesion_principal', 'label' => 'Lesión principal',   'type' => 'string',   'required' => false, 'default_checked' => true],
                    ['name' => 'zona_afectada',    'label' => 'Zona afectada',      'type' => 'select',   'required' => false, 'default_checked' => true, 'options' => ['cervical', 'lumbar', 'hombro', 'rodilla', 'tobillo', 'otra']],
                    ['name' => 'activo',           'label' => '¿Paciente activo?',  'type' => 'boolean',  'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_sessions',   'question' => '¿Cada paciente tendrá sesiones de fisioterapia registradas?', 'yes_creates_relation' => ['type' => 'hasMany', 'target' => 'sesiones']],
                    ['id' => 'has_treatment',  'question' => '¿Se lleva un plan de tratamiento por paciente?',              'yes_creates_relation' => ['type' => 'hasMany', 'target' => 'tratamientos']],
                ],
            ],
            [
                'display_name' => 'Sesiones',
                'slug'         => 'sesiones',
                'description'  => 'Sesiones de fisioterapia',
                'suggested_fields' => [
                    ['name' => 'fecha',            'label' => 'Fecha',              'type' => 'date',     'required' => true,  'default_checked' => true],
                    ['name' => 'tecnicas',         'label' => 'Técnicas aplicadas', 'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'evolucion',        'label' => 'Evolución',          'type' => 'select',   'required' => false, 'default_checked' => true, 'options' => ['mejora', 'estable', 'empeora']],
                    ['name' => 'dolor_inicio',     'label' => 'Dolor al inicio (0-10)', 'type' => 'integer', 'required' => false, 'default_checked' => false],
                    ['name' => 'dolor_fin',        'label' => 'Dolor al final (0-10)',  'type' => 'integer', 'required' => false, 'default_checked' => false],
                    ['name' => 'notas',            'label' => 'Notas',              'type' => 'longtext', 'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_patient', 'question' => '¿La sesión está asociada a un paciente?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'pacientes']],
                ],
            ],
        ],
        'nutrici' => [
            [
                'display_name' => 'Pacientes',
                'slug'         => 'pacientes',
                'description'  => 'Personas en seguimiento nutricional',
                'suggested_fields' => [
                    ['name' => 'nombre_completo',  'label' => 'Nombre completo',    'type' => 'string',   'required' => true,  'default_checked' => true],
                    ['name' => 'fecha_nacimiento', 'label' => 'Fecha de nacimiento','type' => 'date',     'required' => false, 'default_checked' => true],
                    ['name' => 'email',            'label' => 'Email',              'type' => 'email',    'required' => false, 'default_checked' => true],
                    ['name' => 'objetivo',         'label' => 'Objetivo',           'type' => 'select',   'required' => false, 'default_checked' => true, 'options' => ['perder peso', 'ganar masa', 'mantenimiento', 'mejorar hábitos']],
                    ['name' => 'alergias',         'label' => 'Alergias / intolerancias', 'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'activo',           'label' => '¿Paciente activo?',  'type' => 'boolean',  'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_tracking', 'question' => '¿Se registran revisiones periódicas de peso y medidas?', 'yes_creates_relation' => ['type' => 'hasMany', 'target' => 'seguimientos']],
                    ['id' => 'has_diet',     'question' => '¿Se gestionan planes de dieta o menús?',                'yes_suggests_entity'  => 'dietas'],
                ],
            ],
            [
                'display_name' => 'Seguimientos',
                'slug'         => 'seguimientos',
                'description'  => 'Revisiones periódicas de evolución',
                'suggested_fields' => [
                    ['name' => 'fecha',          'label' => 'Fecha',            'type' => 'date',    'required' => true,  'default_checked' => true],
                    ['name' => 'peso_kg',        'label' => 'Peso (kg)',        'type' => 'decimal', 'required' => false, 'default_checked' => true],
                    ['name' => 'imc',            'label' => 'IMC',              'type' => 'decimal', 'required' => false, 'default_checked' => true],
                    ['name' => 'grasa_corporal', 'label' => '% Grasa corporal', 'type' => 'decimal', 'required' => false, 'default_checked' => false],
                    ['name' => 'cintura_cm',     'label' => 'Cintura (cm)',     'type' => 'decimal', 'required' => false, 'default_checked' => false],
                    ['name' => 'notas',          'label' => 'Observaciones',    'type' => 'longtext','required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_patient', 'question' => '¿El seguimiento pertenece a un paciente?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'pacientes']],
                ],
            ],
        ],
        'veterinar' => [
            [
                'display_name' => 'Mascotas',
                'slug'         => 'mascotas',
                'description'  => 'Animales registrados en la consulta',
                'suggested_fields' => [
                    ['name' => 'nombre',          'label' => 'Nombre',           'type' => 'string',  'required' => true,  'default_checked' => true],
                    ['name' => 'especie',         'label' => 'Especie',          'type' => 'select',  'required' => true,  'default_checked' => true, 'options' => ['perro', 'gato', 'conejo', 'ave', 'reptil', 'otro']],
                    ['name' => 'raza',            'label' => 'Raza',             'type' => 'string',  'required' => false, 'default_checked' => true],
                    ['name' => 'fecha_nacimiento','label' => 'Fecha de nacimiento','type' => 'date',   'required' => false, 'default_checked' => true],
                    ['name' => 'peso_kg',         'label' => 'Peso (kg)',        'type' => 'decimal', 'required' => false, 'default_checked' => false],
                    ['name' => 'chip',            'label' => 'Nº de chip',       'type' => 'string',  'required' => false, 'default_checked' => false],
                    ['name' => 'esterilizado',    'label' => '¿Esterilizado?',   'type' => 'boolean', 'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_owner',   'question' => '¿Cada mascota tiene un propietario registrado?', 'yes_suggests_entity'  => 'propietarios'],
                    ['id' => 'has_visits',  'question' => '¿Se registran las visitas/consultas?',            'yes_creates_relation' => ['type' => 'hasMany', 'target' => 'consultas']],
                    ['id' => 'has_vaccines','question' => '¿Se lleva control de vacunas?',                   'yes_suggests_entity'  => 'vacunas'],
                ],
            ],
            [
                'display_name' => 'Consultas',
                'slug'         => 'consultas',
                'description'  => 'Visitas y consultas veterinarias',
                'suggested_fields' => [
                    ['name' => 'fecha',       'label' => 'Fecha',           'type' => 'date',     'required' => true,  'default_checked' => true],
                    ['name' => 'motivo',      'label' => 'Motivo',          'type' => 'string',   'required' => true,  'default_checked' => true],
                    ['name' => 'diagnostico', 'label' => 'Diagnóstico',     'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'tratamiento', 'label' => 'Tratamiento',     'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'peso_kg',     'label' => 'Peso en consulta','type' => 'decimal',  'required' => false, 'default_checked' => false],
                    ['name' => 'coste',       'label' => 'Coste (€)',       'type' => 'decimal',  'required' => false, 'default_checked' => false],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_pet', 'question' => '¿La consulta está asociada a una mascota?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'mascotas']],
                ],
            ],
        ],
        'yoga|pilates|meditaci|bienestar' => [
            [
                'display_name' => 'Alumnos',
                'slug'         => 'alumnos',
                'description'  => 'Personas inscritas en las clases',
                'suggested_fields' => [
                    ['name' => 'nombre_completo', 'label' => 'Nombre completo', 'type' => 'string',  'required' => true,  'default_checked' => true],
                    ['name' => 'email',           'label' => 'Email',           'type' => 'email',   'required' => false, 'default_checked' => true],
                    ['name' => 'telefono',        'label' => 'Teléfono',        'type' => 'string',  'required' => false, 'default_checked' => true],
                    ['name' => 'nivel',           'label' => 'Nivel',           'type' => 'select',  'required' => false, 'default_checked' => true, 'options' => ['principiante', 'intermedio', 'avanzado']],
                    ['name' => 'tipo_bono',       'label' => 'Tipo de bono',    'type' => 'select',  'required' => false, 'default_checked' => false, 'options' => ['mensual', 'trimestral', 'clase suelta']],
                    ['name' => 'activo',          'label' => '¿Alumno activo?', 'type' => 'boolean', 'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_classes',  'question' => '¿Los alumnos se apuntan a clases o grupos?', 'yes_suggests_entity'  => 'clases'],
                    ['id' => 'has_payments', 'question' => '¿Se registran pagos o bonos?',               'yes_suggests_entity'  => 'pagos'],
                ],
            ],
            [
                'display_name' => 'Clases',
                'slug'         => 'clases',
                'description'  => 'Clases y grupos programados',
                'suggested_fields' => [
                    ['name' => 'nombre',           'label' => 'Nombre',            'type' => 'string',  'required' => true,  'default_checked' => true],
                    ['name' => 'dia_semana',       'label' => 'Día de la semana',  'type' => 'select',  'required' => false, 'default_checked' => true, 'options' => ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo']],
                    ['name' => 'hora_inicio',      'label' => 'Hora de inicio',    'type' => 'string',  'required' => false, 'default_checked' => true],
                    ['name' => 'duracion_minutos', 'label' => 'Duración (min)',    'type' => 'integer', 'required' => false, 'default_checked' => true],
                    ['name' => 'plazas_maximas',   'label' => 'Plazas máximas',   'type' => 'integer', 'required' => false, 'default_checked' => false],
                    ['name' => 'nivel',            'label' => 'Nivel',             'type' => 'select',  'required' => false, 'default_checked' => false, 'options' => ['principiante', 'intermedio', 'avanzado']],
                ],
                'relationship_questions' => [
                    ['id' => 'has_students',  'question' => '¿Los alumnos se inscriben en la clase?',          'yes_creates_relation' => ['type' => 'belongsToMany', 'target' => 'alumnos']],
                    ['id' => 'has_instructor','question' => '¿Cada clase la imparte un instructor concreto?',   'yes_creates_relation' => ['type' => 'belongsTo',     'target' => 'instructores']],
                ],
            ],
        ],
        'peluquer|estetica|belleza|spa' => [
            [
                'display_name' => 'Clientes',
                'slug'         => 'clientes',
                'description'  => 'Clientes del establecimiento',
                'suggested_fields' => [
                    ['name' => 'nombre_completo', 'label' => 'Nombre completo', 'type' => 'string',  'required' => true,  'default_checked' => true],
                    ['name' => 'telefono',        'label' => 'Teléfono',        'type' => 'string',  'required' => false, 'default_checked' => true],
                    ['name' => 'email',           'label' => 'Email',           'type' => 'email',   'required' => false, 'default_checked' => false],
                    ['name' => 'notas',           'label' => 'Notas / preferencias', 'type' => 'longtext', 'required' => false, 'default_checked' => true],
                    ['name' => 'activo',          'label' => '¿Cliente activo?','type' => 'boolean', 'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_appointments', 'question' => '¿Los clientes tienen citas programadas?',    'yes_creates_relation' => ['type' => 'hasMany', 'target' => 'citas']],
                    ['id' => 'has_services',     'question' => '¿Se registran los servicios contratados?',   'yes_suggests_entity'  => 'servicios'],
                ],
            ],
            [
                'display_name' => 'Citas',
                'slug'         => 'citas',
                'description'  => 'Reservas y citas',
                'suggested_fields' => [
                    ['name' => 'fecha',   'label' => 'Fecha',   'type' => 'date',   'required' => true,  'default_checked' => true],
                    ['name' => 'hora',    'label' => 'Hora',    'type' => 'string', 'required' => true,  'default_checked' => true],
                    ['name' => 'servicio','label' => 'Servicio','type' => 'string', 'required' => false, 'default_checked' => true],
                    ['name' => 'estado',  'label' => 'Estado',  'type' => 'select', 'required' => false, 'default_checked' => true, 'options' => ['pendiente', 'confirmada', 'realizada', 'cancelada']],
                    ['name' => 'precio',  'label' => 'Precio (€)', 'type' => 'decimal', 'required' => false, 'default_checked' => false],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_client', 'question' => '¿La cita está asociada a un cliente?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'clientes']],
                ],
            ],
        ],
        '_default' => [
            [
                'display_name' => 'Clientes',
                'slug'         => 'clientes',
                'description'  => 'Personas o empresas a las que se presta servicio',
                'suggested_fields' => [
                    ['name' => 'nombre',    'label' => 'Nombre',    'type' => 'string',  'required' => true,  'default_checked' => true],
                    ['name' => 'email',     'label' => 'Email',     'type' => 'email',   'required' => false, 'default_checked' => true],
                    ['name' => 'telefono',  'label' => 'Teléfono',  'type' => 'string',  'required' => false, 'default_checked' => true],
                    ['name' => 'notas',     'label' => 'Notas',     'type' => 'longtext','required' => false, 'default_checked' => false],
                    ['name' => 'activo',    'label' => '¿Activo?',  'type' => 'boolean', 'required' => false, 'default_checked' => true],
                ],
                'relationship_questions' => [
                    ['id' => 'has_appointments', 'question' => '¿Los clientes tienen citas o reservas?',  'yes_creates_relation' => ['type' => 'hasMany', 'target' => 'citas']],
                    ['id' => 'has_invoices',     'question' => '¿Se emiten facturas o presupuestos?',     'yes_suggests_entity'  => 'facturas'],
                ],
            ],
            [
                'display_name' => 'Citas',
                'slug'         => 'citas',
                'description'  => 'Reservas y citas',
                'suggested_fields' => [
                    ['name' => 'fecha',   'label' => 'Fecha',    'type' => 'date',   'required' => true,  'default_checked' => true],
                    ['name' => 'hora',    'label' => 'Hora',     'type' => 'string', 'required' => false, 'default_checked' => true],
                    ['name' => 'motivo',  'label' => 'Motivo',   'type' => 'string', 'required' => false, 'default_checked' => true],
                    ['name' => 'estado',  'label' => 'Estado',   'type' => 'select', 'required' => false, 'default_checked' => true, 'options' => ['pendiente', 'confirmada', 'realizada', 'cancelada']],
                    ['name' => 'notas',   'label' => 'Notas',    'type' => 'longtext','required' => false, 'default_checked' => false],
                ],
                'relationship_questions' => [
                    ['id' => 'belongs_client', 'question' => '¿La cita está asociada a un cliente?', 'yes_creates_relation' => ['type' => 'belongsTo', 'target' => 'clientes']],
                ],
            ],
        ],
    ];
}
