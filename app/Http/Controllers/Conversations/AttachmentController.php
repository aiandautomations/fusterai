<?php

namespace App\Http\Controllers\Conversations;

use App\Domains\Conversation\Models\Attachment;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /**
     * Serve an attachment to agents who can view its conversation.
     */
    public function show(Attachment $attachment): StreamedResponse
    {
        $this->authorize('view', $attachment->thread->conversation);

        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response(
            $attachment->path,
            $attachment->filename,
            ['X-Content-Type-Options' => 'nosniff'],
            $attachment->isSafeInline() ? 'inline' : 'attachment',
        );
    }
}
