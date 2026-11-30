<?php

namespace App\Domains\AI\Jobs;

use App\Domains\AI\Models\KbDocument;
use App\Services\AiSettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Enums\Lab;

class IndexKbDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly KbDocument $document,
    ) {
        $this->onQueue('ai');
    }

    public function handle(): void
    {
        if (! app(AiSettingsService::class)->canIndexDocuments($this->document->knowledgeBase->workspace_id)) {
            $this->recordIndexError('Indexing needs an OpenAI API key for embeddings. Set OPENAI_API_KEY on the server or choose an OpenAI provider in Settings → AI, then save this document again.');

            return;
        }

        $text = $this->document->title."\n\n".$this->document->content;
        $text = mb_substr($text, 0, 8000);

        app(AiSettingsService::class)->withWorkspaceCredentials(
            $this->document->knowledgeBase->workspace_id,
            function (Lab $lab) use ($text): void {
                // Anthropic does not provide an embeddings API; fall back to OpenAI.
                $embeddingsLab = ($lab === Lab::Anthropic) ? Lab::OpenAI : $lab;

                $response = Embeddings::for([$text])->generate($embeddingsLab);

                $this->document->embedding = $response->first();
                $this->document->indexed_at = now();
            }
        );

        // Clear any previous index error
        $meta = $this->document->meta ?? [];
        unset($meta['index_error']);
        $this->document->meta = $meta;
        $this->document->save();
    }

    public function failed(\Throwable $e): void
    {
        $this->recordIndexError($e->getMessage());
    }

    private function recordIndexError(string $message): void
    {
        $meta = $this->document->meta ?? [];
        $meta['index_error'] = $message;
        $this->document->update(['meta' => $meta]);
    }
}
