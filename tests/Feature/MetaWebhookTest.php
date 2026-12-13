<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\Chat\FetchCustomerProfileJob;
use App\Jobs\Chat\FetchInboundMediaJob;
use App\Models\Pos\Chat\ChatMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MetaWebhookTest extends TestCase
{
    use CreatesChatSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createChatSchema();

        config(['services.messenger.app_secret' => 'secret', 'services.messenger.page_access_token' => 'token']);

        Http::preventStrayRequests();
        Queue::fake();
    }

    public function test_it_stores_a_message_once_when_meta_sends_it_twice(): void
    {
        $event = $this->messengerEvent(['mid' => 'm1', 'text' => 'Hello']);

        $this->sendWebhook($event)->assertOk();
        $this->sendWebhook($event)->assertOk();

        $message = ChatMessage::query()->sole();
        $this->assertSame('Hello', $message->body);
        $this->assertSame(1, $message->conversation->unread_count);
        Queue::assertPushed(FetchCustomerProfileJob::class, 1);
    }

    public function test_it_refuses_a_request_with_a_wrong_signature(): void
    {
        $this->postJson('api/webhooks/meta', $this->messengerEvent(['mid' => 'm1', 'text' => 'Hello']), [
            'X-Hub-Signature-256' => 'sha256=wrong',
        ])->assertForbidden();

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_it_keeps_the_text_and_every_file_of_one_message(): void
    {
        $this->sendWebhook($this->messengerEvent(['mid' => 'm1', 'text' => 'These two', 'attachments' => [
            ['type' => 'image', 'payload' => ['url' => 'https://cdn.example/1.jpg']],
            ['type' => 'file', 'payload' => ['url' => 'https://cdn.example/2.pdf']],
        ]]));

        $this->assertSame(
            [['image', 'These two', 'https://cdn.example/1.jpg'], ['document', null, 'https://cdn.example/2.pdf']],
            ChatMessage::query()->orderBy('id')->get()
                ->map(fn (ChatMessage $message): array => [$message->type, $message->body, $message->media_url])->all()
        );
        Queue::assertPushed(FetchInboundMediaJob::class, 2);
    }

    public function test_it_links_a_customers_answer_to_the_message_it_quotes(): void
    {
        $quoted = $this->createMessage($this->createConversation());

        $this->sendWebhook($this->messengerEvent(['mid' => 'm2', 'text' => 'This one', 'reply_to' => ['mid' => 'mid-question']]));

        $this->assertDatabaseHas('chat_messages', ['external_message_id' => 'm2', 'reply_to_message_id' => $quoted->id]);
    }

    public function test_it_adds_a_reply_that_was_written_in_the_messenger_app(): void
    {
        $conversation = $this->createConversation(['unread_count' => 2]);

        $this->sendWebhook($this->messengerEcho(['mid' => 'm3', 'text' => 'Sent from my phone']));

        $this->assertDatabaseHas('chat_messages', ['external_message_id' => 'm3', 'direction' => 'outbound', 'status' => 'sent']);
        $this->assertSame(0, $conversation->refresh()->unread_count);
    }

    public function test_it_does_not_add_our_own_reply_a_second_time(): void
    {
        $reply = $this->createMessage($this->createConversation(), [
            'direction' => 'outbound',
            'body' => 'Yes!',
            'status' => 'queued',
            'external_message_id' => null,
        ]);

        $this->sendWebhook($this->messengerEcho(['mid' => 'm4', 'text' => 'Yes!']));

        $this->assertDatabaseCount('chat_messages', 1);
        $this->assertSame('m4', $reply->refresh()->external_message_id);
    }

    public function test_it_follows_delivered_and_read_and_never_goes_back(): void
    {
        $reply = $this->createMessage($this->createConversation(), [
            'direction' => 'outbound',
            'status' => 'sent',
            'sent_at' => now()->subMinute(),
        ]);
        $delivery = $this->messagingPayload(['sender' => ['id' => 'customer-1'], 'delivery' => ['mids' => ['mid-question']]]);

        $this->sendWebhook($delivery);
        $this->assertSame('delivered', $reply->refresh()->status);

        $this->sendWebhook($this->messagingPayload([
            'sender' => ['id' => 'customer-1'],
            'read' => ['watermark' => now()->getTimestampMs()],
        ]));
        $this->assertSame('read', $reply->refresh()->status);

        $this->sendWebhook($delivery);
        $this->assertSame('read', $reply->refresh()->status);
    }

    public function test_it_clears_a_message_the_customer_took_back(): void
    {
        $message = $this->createMessage($this->createConversation());

        $this->sendWebhook($this->messengerEvent(['mid' => 'mid-question', 'is_deleted' => true]));

        $this->assertSame(['deleted', null], [$message->refresh()->type, $message->body]);
    }

    public function test_it_stores_a_whatsapp_photo_with_its_caption(): void
    {
        $this->sendWebhook(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'contacts' => [['wa_id' => '8801700000000', 'profile' => ['name' => 'Karim']]],
            'messages' => [[
                'id' => 'wamid.1',
                'from' => '8801700000000',
                'type' => 'image',
                'image' => ['id' => 'media-1', 'caption' => 'Like this'],
            ]],
        ]]]]]]);

        $message = ChatMessage::query()->sole();
        $this->assertSame(['image', 'Like this', 'media-1'], [$message->type, $message->body, $message->media_id]);
        $this->assertSame(['whatsapp', 'Karim'], [$message->conversation->channel, $message->conversation->profile_name]);
        Queue::assertPushed(FetchInboundMediaJob::class);
    }

    public function test_it_keeps_its_own_copy_of_a_customers_file(): void
    {
        Storage::fake(config('filesystems.default'));
        Http::fake(['cdn.example/*' => Http::response('sound', 200, ['Content-Type' => 'audio/ogg; codecs=opus'])]);
        $message = $this->createMessage($this->createConversation(), ['type' => 'audio', 'media_url' => 'https://cdn.example/voice']);

        app()->call([new FetchInboundMediaJob($message->id), 'handle']);

        $message->refresh();
        $this->assertSame('audio/ogg', $message->media_mime_type);
        $this->assertStringNotContainsString('cdn.example', $message->media_url);
        $this->assertCount(1, Storage::disk(config('filesystems.default'))->allFiles('chat/inbound'));
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function messengerEvent(array $message): array
    {
        return $this->messagingPayload(['sender' => ['id' => 'customer-1'], 'recipient' => ['id' => 'page'], 'message' => $message]);
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function messengerEcho(array $message): array
    {
        return $this->messagingPayload([
            'sender' => ['id' => 'page'],
            'recipient' => ['id' => 'customer-1'],
            'message' => [...$message, 'is_echo' => true],
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function messagingPayload(array $event): array
    {
        return ['object' => 'page', 'entry' => [['messaging' => [$event]]]];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendWebhook(array $payload): TestResponse
    {
        return $this->postJson('api/webhooks/meta', $payload, [
            'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', json_encode($payload), 'secret'),
        ]);
    }
}
