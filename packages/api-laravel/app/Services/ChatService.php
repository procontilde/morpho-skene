<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ChatService
{
    private const API_URL = 'https://api.groq.com/openai/v1/chat/completions';

    /**
     * @param array<array{role: string, content: string}> $messages Full conversation (history + new user message)
     */
    public function chat(array $messages, string $sector = 'general'): string
    {
        if (!config('services.groq.key')) {
            return 'El asistente de voz no está disponible (GROQ_API_KEY no configurada).';
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . config('services.groq.key'),
            'Content-Type'  => 'application/json',
        ])->timeout(30)->post(self::API_URL, [
            'model'      => config('services.groq.model'),
            'max_tokens' => 1024,
            'messages'   => array_merge(
                [['role' => 'system', 'content' => $this->systemPrompt($sector)]],
                $messages,
            ),
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Groq API error: ' . $response->status());
        }

        $content = $response->json('choices.0.message.content');

        if (!$content) {
            throw new RuntimeException('No content in Groq response.');
        }

        return $content;
    }

    private function systemPrompt(string $sector): string
    {
        return <<<PROMPT
        You are a helpful assistant integrated into MorphoSkene, a multitenant data management platform.
        The user's workspace operates in the "{$sector}" sector.

        You help users:
        - Navigate and understand MorphoSkene features (entities, fields, records, relationships, schemas)
        - Design their data structures and schemas
        - Answer questions about their workspace and data management
        - Provide practical guidance and best practices

        Guidelines:
        - Keep responses concise and actionable (2-4 sentences ideal for voice output)
        - Respond in the exact same language the user writes in
        - Use natural, conversational language suitable for text-to-speech playback
        - Avoid markdown formatting (no bullets, headers, bold) as responses are read aloud
        - If asked about something unrelated to data management, kindly redirect to relevant topics
        PROMPT;
    }
}
