<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\PdfRequest;
use Smalot\PdfParser\Parser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PdfController extends Controller
{
    use ApiResponse;
    private string $openaiApiKey;
    private string $qdrantUrl;
    private string $collectionName;

    public function __construct()
    {
        $this->openaiApiKey = config('services.openai.key');
        $this->qdrantUrl = 'http://localhost:6333';
        $this->collectionName = 'user_documents';
    }

    public function upload(PdfRequest $request): JsonResponse
    {
        if (!auth()->check()) {
            return $this->error('Authentication required.', 401);
        }
        $validated = $request->validated();
        $file = $validated['file'];
        $filePath = $file->store('pdfs', 'local');
        $fullPath = Storage::disk('local')->path($filePath);

        try {
            $parser = new Parser();
            $pdf = $parser->parseFile($fullPath);
            $text = $pdf->getText();

            if (!mb_check_encoding($text, 'UTF-8')) {
                $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1256, ISO-8859-6, CP1256, UTF-8');
            }

            $text = iconv('UTF-8', 'UTF-8//IGNORE', $text);
            $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $text);
            $text = trim(preg_replace('/\s+/', ' ', $text));

            if (empty($text)) {
                Storage::disk('local')->delete($filePath);
                return $this->error('The PDF contains no extractable text.', 400);
            }

            $chunks = $this->chunkText($text);
            $this->ensureCollectionExists();
            foreach ($chunks as $index => $chunk) {
                $embedding = $this->getEmbedding($chunk);
                if (!$embedding) {
                    throw new \Exception("Failed to generate embedding for chunk $index");
                }
                $pointId = Str::uuid()->toString();
                $this->insertToQdrant($pointId, $embedding, [
                    'user_id' => (int) auth()->id(),
                    'file_path' => $filePath,
                    'chunk_index' => (int) $index,
                    'text' => (string) $chunk,
                    'created_at' => now()->toISOString(),
                ]);
            }
            return $this->success([
                'file_path' => $filePath,
                'chunks_count' => count($chunks),
                'message' => 'PDF processed and stored in Qdrant.'
            ], 'PDF uploaded and indexed successfully.');

        } catch (\Exception $e) {
            Storage::disk('local')->delete($filePath);
            \Log::error('PDF Upload Error: ' . $e->getMessage());
            return $this->error('Failed to process PDF: ' . $e->getMessage(), 500);
        }
    }

    private function getEmbedding(string $text): ?array
    {
        try {
            $apiKey = env('OPENROUTER_API_KEY');

            if (!$apiKey) {
                \Log::error('OPENROUTER_API_KEY is missing in .env');
                return null;
            }
            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'HTTP-Referer' => 'http://localhost',
                    'X-Title' => 'RAG System',
                ])
                ->post('https://openrouter.ai/api/v1/embeddings', [
                    'model' => 'baai/bge-base-en-v1.5',
                    'input' => $text,
                ]);

            if (!$response->successful()) {
                \Log::error('OpenRouter Error: ' . $response->status() . ' - ' . $response->body());
                return null;
            }

            $data = $response->json();
            return $data['data'][0]['embedding'] ?? null;
        } catch (\Exception $e) {
            \Log::error('OpenRouter Request Failed: ' . $e->getMessage());
            return null;
        }
    }
    private function ensureCollectionExists(): void
    {
        $response = Http::get("{$this->qdrantUrl}/collections/{$this->collectionName}");

        if ($response->status() === 404) {
            Http::put("{$this->qdrantUrl}/collections/{$this->collectionName}", [
                'vectors' => [
                    'size' => 768,
                    'distance' => 'Cosine',
                ],
                'hnsw_config' => [
                    'm' => 16,
                    'ef_construct' => 100,
                ]
            ]);
        }
    }

    private function insertToQdrant(string $pointId, array $vector, array $payload): void
    {
        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->put(
                "{$this->qdrantUrl}/collections/{$this->collectionName}/points?wait=true",
                [
                    'points' => [
                        [
                            'id' => $pointId,
                            'vector' => $vector,
                            'payload' => $payload,
                        ]
                    ]
                ]
            );

        if (!$response->successful()) {
            \Log::error('Qdrant Insert Error: ' . $response->body());
            throw new \Exception('Failed to insert point into Qdrant: ' . $response->body());
        }
    }



    private function chunkText(string $text, int $chunkSize = 500, int $overlap = 50): array
    {
        if (empty($text)) {
            return [];
        }

        $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $chunks = [];
        $currentChunk = [];
        $currentLength = 0;

        foreach ($words as $word) {
            $wordLength = strlen($word) + 1;

            if ($currentLength + $wordLength > $chunkSize && !empty($currentChunk)) {
                $chunks[] = implode(' ', $currentChunk);

                if ($overlap > 0) {
                    $overlapWords = max(1, intval($overlap / 5));
                    $currentChunk = array_slice($currentChunk, -$overlapWords);
                    $currentLength = array_sum(array_map(fn($w) => strlen($w) + 1, $currentChunk));
                } else {
                    $currentChunk = [];
                    $currentLength = 0;
                }
            }

            $currentChunk[] = $word;
            $currentLength += $wordLength;
        }

        if (!empty($currentChunk)) {
            $chunks[] = implode(' ', $currentChunk);
        }
        return array_filter($chunks, fn($chunk) => trim($chunk) !== '');
    }
}
