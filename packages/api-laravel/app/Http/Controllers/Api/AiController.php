<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VirtualEntity;
use App\Services\AgentService;
use App\Services\ChatService;
use App\Services\SchemaInferenceService;
use App\Services\SectorSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AiController extends Controller
{
    public function __construct(
        private readonly SchemaInferenceService  $inference,
        private readonly SectorSuggestionService $suggestion,
        private readonly ChatService             $chat,
        private readonly AgentService            $agent,
    ) {}

    /**
     * Infer a VirtualEntity schema from a natural language description.
     * Pass apply: true to persist the result directly as a new VirtualEntity.
     */
    public function inferSchema(Request $request): JsonResponse
    {
        $data = $request->validate([
            'description' => 'required|string|min:10|max:2000',
            'apply'       => 'boolean',
        ]);

        $sector = app('current_workspace')->settings['sector'] ?? 'general';

        try {
            $schema = $this->inference->infer($data['description'], $sector);
        } catch (RuntimeException $e) {
            logger()->error('Schema inference failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'AI inference unavailable. Try again later.'], 503);
        }

        if (!($data['apply'] ?? false)) {
            return response()->json(['schema' => $schema]);
        }

        if (VirtualEntity::where('slug', $schema['slug'])->exists()) {
            return response()->json([
                'errors' => ['slug' => ['Slug already taken in this workspace. Adjust your description or rename.']],
                'schema' => $schema,
            ], 422);
        }

        $entity = VirtualEntity::create($schema);

        return response()->json(['schema' => $schema, 'entity' => $entity], 201);
    }

    public function suggestEntities(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sector' => 'required|string|min:3|max:200',
        ]);

        try {
            $entities = $this->suggestion->suggest($data['sector']);
        } catch (RuntimeException $e) {
            logger()->error('Sector suggestion failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'AI suggestion unavailable. Try again later.'], 503);
        }

        return response()->json([
            'sector'   => $data['sector'],
            'entities' => $entities,
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message'            => 'required|string|min:1|max:2000',
            'history'            => 'array|max:20',
            'history.*.role'     => 'required|in:user,assistant',
            'history.*.content'  => 'required|string|max:2000',
        ]);

        $sector = app('current_workspace')->settings['sector'] ?? 'general';

        $messages = array_map(
            fn ($m) => ['role' => $m['role'], 'content' => $m['content']],
            $data['history'] ?? [],
        );
        $messages[] = ['role' => 'user', 'content' => $data['message']];

        try {
            $reply = $this->chat->chat($messages, $sector);
        } catch (RuntimeException $e) {
            logger()->error('Chat failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'AI chat unavailable. Try again later.'], 503);
        }

        return response()->json(['reply' => $reply]);
    }

    public function agent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message'           => 'required|string|min:1|max:2000',
            'history'           => 'array|max:20',
            'history.*.role'    => 'required|in:user,assistant',
            'history.*.content' => 'required|string|max:4000',
        ]);

        $sector = app('current_workspace')->settings['sector'] ?? 'general';

        $messages   = array_map(
            fn ($m) => ['role' => $m['role'], 'content' => $m['content']],
            $data['history'] ?? [],
        );
        $messages[] = ['role' => 'user', 'content' => $data['message']];

        try {
            $result = $this->agent->chat($messages, $sector);
        } catch (RuntimeException $e) {
            logger()->error('Agent failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'AI agent unavailable. Try again later.'], 503);
        }

        return response()->json($result);
    }
}
