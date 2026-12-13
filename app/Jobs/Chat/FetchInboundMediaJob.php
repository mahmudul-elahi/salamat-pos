<?php

namespace App\Jobs\Chat;

use App\Events\Chat\ChatMessageUpdated;
use App\Models\Pos\Chat\ChatMessage;
use App\Services\Chat\ChatChannelRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\MimeTypes;

/**
 * Keeps our own copy of a file a customer sent, because the links Meta gives expire.
 */
class FetchInboundMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $messageId)
    {
        $this->onQueue('meta-message');
    }

    public function handle(ChatChannelRegistry $channels): void
    {
        $message = ChatMessage::query()->with('conversation')->find($this->messageId);

        if (! $message || (! $message->media_id && ! $message->media_url)) {
            return;
        }

        $media = $channels->client($message->conversation->channel)->downloadInboundMedia($message);

        // "audio/ogg; codecs=opus" is stored as "audio/ogg".
        $mimeType = $media['mime_type'] ? trim(strtok($media['mime_type'], ';')) : null;

        // An expired link answers with a web page instead of the file.
        if ($mimeType === 'text/html') {
            return;
        }

        $extension = $mimeType ? (MimeTypes::getDefault()->getExtensions($mimeType)[0] ?? 'bin') : 'bin';
        $path = "chat/inbound/{$message->conversation_id}/{$message->id}.{$extension}";
        $disk = Storage::disk(config('filesystems.default'));

        $disk->put($path, $media['contents']);

        $message->update(['media_url' => $disk->url($path), 'media_mime_type' => $mimeType]);

        ChatMessageUpdated::dispatch($message);
    }
}
