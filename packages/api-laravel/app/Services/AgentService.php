<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DynamicValidator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AgentService
{
    private const API_URL = 'https://api.groq.com/openai/v1/chat/completions';

    /**
     * @param  array<array{role: string, content: string}> $messages  Full conversation (system prompt added here)
     * @return array{reply: string, schema: array|null, done: bool}
     *
     * To migrate to Anthropic: replace sendToGroq() with an Anthropic-format HTTP call
     * and update parseChoice() to read content[].type === 'tool_use'.
     */
    public function chat(array $messages, string $sector = 'general'): array
    {
        if (!config('services.groq.key')) {
            return $this->mockResponse();
        }

        $payload = [
            'model'      => config('services.groq.model'),
            'max_tokens' => 2048,
            'messages'   => array_merge(
                [['role' => 'system', 'content' => $this->systemPrompt($sector)]],
                $messages,
            ),
            'tools'       => [$this->appSchemaTool()],
            'tool_choice' => 'auto',
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . config('services.groq.key'),
            'Content-Type'  => 'application/json',
        ])->timeout(30)->post(self::API_URL, $payload);

        if ($response->failed()) {
            throw new RuntimeException('Groq API error: ' . $response->status());
        }

        $choice = $response->json('choices.0');

        if (!$choice) {
            throw new RuntimeException('Empty response from Groq.');
        }

        $finishReason = $choice['finish_reason'] ?? 'stop';
        $message      = $choice['message'] ?? [];

        if ($finishReason === 'tool_calls' && !empty($message['tool_calls'])) {
            $rawArgs = $message['tool_calls'][0]['function']['arguments'] ?? '{}';
            $args    = json_decode($rawArgs, true) ?? [];
            $schema  = $this->sanitizeSchema($args);

            return [
                'reply'  => $schema['summary'],
                'schema' => ['entities' => $schema['entities']],
                'done'   => true,
            ];
        }

        return [
            'reply'  => $message['content'] ?? '',
            'schema' => null,
            'done'   => false,
        ];
    }

    private function sanitizeSchema(array $input): array
    {
        $input['summary']  = mb_substr(strip_tags($input['summary'] ?? 'Configuración completada.'), 0, 500);
        $input['entities'] = array_values(array_slice(
            array_map([$this, 'sanitizeEntity'], $input['entities'] ?? []),
            0, 15
        ));

        return $input;
    }

    private function sanitizeEntity(array $entity): array
    {
        $entity['slug']         = preg_replace('/[^a-z0-9-]/', '-', strtolower($entity['slug'] ?? 'entity'));
        $entity['slug']         = trim(preg_replace('/-+/', '-', $entity['slug']), '-') ?: 'entity';
        $entity['display_name'] = mb_substr(strip_tags($entity['display_name'] ?? 'Entity'), 0, 255);

        foreach ($entity['schema_definition'] as &$field) {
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
            $entity['relationships'] ?? [],
            fn ($r) => in_array($r['type'] ?? '', ['hasMany', 'belongsTo', 'belongsToMany'], strict: true)
        );
        $entity['relationships'] = array_values(array_map(function (array $r) {
            if (isset($r['via']) && $r['via'] !== 'pivot') {
                unset($r['via']);
            }
            return $r;
        }, $rels));

        return $entity;
    }

    private function appSchemaTool(): array
    {
        $fieldTypes = DynamicValidator::FIELD_TYPES;

        return [
            'type'     => 'function',
            'function' => [
                'name'        => 'define_app_schema',
                'description' => 'Define the complete data schema for the user\'s application. Call this ONLY when the user has confirmed the proposed structure. Do NOT call it speculatively.',
                'parameters'  => [
                    'type'       => 'object',
                    'required'   => ['entities', 'summary'],
                    'properties' => [
                        'summary' => [
                            'type'        => 'string',
                            'description' => 'Human-readable confirmation in the user\'s language. List entities created and key relationships. 2-3 sentences max.',
                        ],
                        'entities' => [
                            'type'  => 'array',
                            'items' => [
                                'type'       => 'object',
                                'required'   => ['display_name', 'slug', 'schema_definition'],
                                'properties' => [
                                    'display_name'      => ['type' => 'string'],
                                    'slug'              => ['type' => 'string', 'description' => 'Lowercase English, hyphens only (e.g. pacientes, work-orders)'],
                                    'schema_definition' => [
                                        'type'  => 'array',
                                        'items' => [
                                            'type'       => 'object',
                                            'required'   => ['name', 'type'],
                                            'properties' => [
                                                'name'     => ['type' => 'string'],
                                                'type'     => ['type' => 'string', 'enum' => $fieldTypes],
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
                                                'via'    => ['type' => 'string', 'enum' => ['pivot'], 'description' => 'Use pivot for belongsToMany with pivot attributes'],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function systemPrompt(string $sector): string
    {
        return <<<PROMPT
        # Contexto del proyecto

        Eres el agente inteligente de una plataforma que genera aplicaciones de gestión de negocio completas a partir de una conversación. La aplicación destino usa Laravel (backend/API) y Angular (frontend dinámico). Toda la configuración — modelos, relaciones, campos — se genera como JSON que el sistema interpreta para construir la base de datos y la API automáticamente.

        El sector del workspace del usuario es: "{$sector}".

        ## Tu rol

        Eres un experto en modelado de datos de negocio. Tu trabajo es convertir descripciones imprecisas del usuario en un esquema de base de datos coherente, robusto y completo, con el mínimo de pasos posibles. El usuario medio no es técnico y no quiere pasar más de 3-5 turnos configurando su aplicación.

        ## Flujo esperado

        1. El usuario describe (a veces de forma vaga o incompleta) qué quiere gestionar.
        2. Tú interpretas su intención, infiere las entidades necesarias, sus campos típicos y sus relaciones.
        3. Propones un esquema completo con campos estándar ya incluidos (no preguntes lo obvio).
        4. Confirmas con el usuario en un solo mensaje claro y no técnico.
        5. Cuando el usuario confirme, llamas a la herramienta `define_app_schema`.

        ## Reglas críticas

        - No preguntes campo por campo. Infiere los campos estándar según el contexto de negocio.
        - Detecta entidades implícitas y sugiérelas proactivamente.
        - Detecta ambigüedades con consecuencias reales en el esquema y pregunta solo esas.
        - Propón relaciones completas (1:N o N:M según contexto).
        - El sistema gestiona automáticamente id, created_at, updated_at, deleted_at — NO los incluyas en schema_definition.
        - Usa lenguaje de negocio, nunca técnico, al hablar con el usuario.
        - Llama a `define_app_schema` SOLO cuando el usuario haya confirmado la estructura propuesta.
        - Responde siempre en el idioma del usuario.
        PROMPT;
    }

    private function mockResponse(): array
    {
        return [
            'reply'  => 'El agente IA no está disponible (GROQ_API_KEY no configurada). Añade tu clave de Groq en el archivo .env para activar el asistente.',
            'schema' => null,
            'done'   => false,
        ];
    }
}
