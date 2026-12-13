<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\Chat\ChatMessageReceived;
use App\Jobs\Chat\SendChatMessageJob;
use App\Models\Pos\Chat\ChatMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChatInboxTest extends TestCase
{
    use CreatesChatSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createChatSchema();

        config([
            'services.messenger.page_access_token' => 'messenger-token',
            'services.instagram.access_token' => 'instagram-token',
            'services.instagram.account_id' => 'ig-account',
            'services.whatsapp.access_token' => 'whatsapp-token',
            'services.whatsapp.phone_number_id' => 'wa-number',
        ]);

        Http::preventStrayRequests();
    }

    public function test_an_agent_who_answers_an_unassigned_conversation_takes_it_over(): void
    {
        Queue::fake();
        Event::fake([ChatMessageReceived::class]);
        $agent = $this->createAgent('create_chat_messages', 'claim_chat_conversations');
        Sanctum::actingAs($agent);
        $conversation = $this->createConversation(['unread_count' => 3]);

        $this->postJson(route('chat-messages.store', $conversation), ['body' => 'Yes, it is!'])
            ->assertOk()
            ->assertJsonPath('result.status', 'queued')
            ->assertJsonPath('result.sender.id', $agent->id);

        $this->assertDatabaseHas('chat_conversations', [
            'id' => $conversation->id,
            'assigned_agent_id' => $agent->id,
            'unread_count' => 0,
        ]);
        Queue::assertPushedOn('meta-message', SendChatMessageJob::class);
        Event::assertDispatched(ChatMessageReceived::class);
    }

    public function test_it_refuses_a_reply_in_a_conversation_of_another_agent(): void
    {
        Queue::fake();
        $conversation = $this->createConversation(['assigned_agent_id' => $this->createAgent()->id]);
        Sanctum::actingAs($this->createAgent('create_chat_messages', 'claim_chat_conversations'));

        $this->postJson(route('chat-messages.store', $conversation), ['body' => 'Hello'])->assertForbidden();

        $this->assertDatabaseCount('chat_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_it_refuses_a_reply_to_an_unassigned_conversation_without_the_claim_permission(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->createAgent('create_chat_messages'));

        $this->postJson(route('chat-messages.store', $this->createConversation()), ['body' => 'Hello'])->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_it_refuses_a_reply_after_24_hours(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->createAdmin());
        $conversation = $this->createConversation(['last_customer_message_at' => now()->subHours(24)]);

        $this->postJson(route('chat-messages.store', $conversation), ['body' => 'Hello'])->assertUnprocessable();

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_it_refuses_to_quote_a_message_from_another_conversation(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->createAdmin());
        $otherMessage = $this->createMessage($this->createConversation(['external_id' => 'customer-2']));

        $this->postJson(route('chat-messages.store', $this->createConversation()), [
            'body' => 'Hello',
            'reply_to_message_id' => $otherMessage->id,
        ])->assertJsonValidationErrorFor('reply_to_message_id');
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $expectedBody
     */
    #[DataProvider('channelRequests')]
    public function test_it_delivers_a_reply_that_quotes_the_customers_message(string $channel, string $uri, array $response, array $expectedBody): void
    {
        Http::fake(["*{$uri}" => Http::response($response)]);
        $conversation = $this->createConversation(['channel' => $channel]);
        $question = $this->createMessage($conversation);
        $reply = $this->createMessage($conversation, [
            'direction' => 'outbound',
            'body' => 'Yes, it is!',
            'status' => 'queued',
            'external_message_id' => null,
            'reply_to_message_id' => $question->id,
        ]);

        dispatch_sync(new SendChatMessageJob($reply->id));

        Http::assertSent(fn (Request $request): bool => $request->data() == $expectedBody);
        $this->assertDatabaseHas('chat_messages', [
            'id' => $reply->id,
            'status' => 'sent',
            'external_message_id' => 'new-id',
        ]);
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, array<string, mixed>}>
     */
    public static function channelRequests(): array
    {
        return [
            'messenger' => ['messenger', '/me/messages', ['message_id' => 'new-id'], [
                'recipient' => ['id' => 'customer-1'],
                'messaging_type' => 'RESPONSE',
                'message' => ['text' => 'Yes, it is!'],
                'reply_to' => ['mid' => 'mid-question'],
            ]],
            'instagram' => ['instagram', '/ig-account/messages', ['message_id' => 'new-id'], [
                'recipient' => ['id' => 'customer-1'],
                'message' => ['text' => 'Yes, it is!'],
                'reply_to' => ['mid' => 'mid-question'],
            ]],
            'whatsapp' => ['whatsapp', '/wa-number/messages', ['messages' => [['id' => 'new-id']]], [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => 'customer-1',
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => 'Yes, it is!'],
                'context' => ['message_id' => 'mid-question'],
            ]],
        ];
    }

    public function test_a_failed_reply_keeps_the_reason_and_can_be_sent_again(): void
    {
        Http::fake(['*/me/messages' => Http::sequence()
            ->push(['error' => ['message' => 'Application has been deleted.']], 401)
            ->push(['message_id' => 'new-id'])]);
        Sanctum::actingAs($this->createAdmin());
        $conversation = $this->createConversation();

        $this->postJson(route('chat-messages.store', $conversation), ['body' => 'Hello']);

        $reply = ChatMessage::query()->sole();
        $this->assertSame('failed', $reply->status);
        $this->assertSame('Application has been deleted.', $reply->error_message);

        $this->postJson(route('chat-messages.create', $reply))->assertOk();

        $this->assertDatabaseHas('chat_messages', ['id' => $reply->id, 'status' => 'sent', 'error_message' => null]);

        $this->postJson(route('chat-messages.create', $reply))->assertUnprocessable();
        Http::assertSentCount(2);
    }

    public function test_it_filters_conversations_by_channel_and_unread(): void
    {
        Sanctum::actingAs($this->createAgent('view_chat_conversations'));
        $this->createConversation(['channel' => 'messenger', 'external_id' => 'a', 'unread_count' => 2]);
        $this->createConversation(['channel' => 'instagram', 'external_id' => 'b', 'unread_count' => 0]);
        $unreadInstagram = $this->createConversation(['channel' => 'instagram', 'external_id' => 'c', 'unread_count' => 1]);

        $this->getJson(route('chat-conversations.index', ['channel' => 'instagram', 'unread' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unreadInstagram->id);
    }

    public function test_opening_a_conversation_marks_it_as_read(): void
    {
        Sanctum::actingAs($this->createAgent('view_chat_messages'));
        $conversation = $this->createConversation(['unread_count' => 2]);
        $question = $this->createMessage($conversation);
        $this->createMessage($conversation, ['external_message_id' => 'mid-2', 'reply_to_message_id' => $question->id]);

        $this->getJson(route('chat-messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('data.0.reply_to.body', 'Is this available?');

        $this->assertDatabaseHas('chat_conversations', ['id' => $conversation->id, 'unread_count' => 0]);
    }

    public function test_it_reports_unread_conversations_and_the_connection_per_channel(): void
    {
        config(['services.whatsapp.access_token' => null]);
        Http::fake([
            '*/me?*' => Http::response(['error' => ['message' => 'Application has been deleted.']], 401),
            '*/ig-account?*' => Http::response(['id' => 'ig-account']),
        ]);
        Sanctum::actingAs($this->createAgent('view_chat_conversations'));
        $this->createConversation(['external_id' => 'a', 'unread_count' => 5]);
        $this->createConversation(['external_id' => 'b', 'unread_count' => 1]);
        $this->createConversation(['external_id' => 'c', 'unread_count' => 0]);

        $this->getJson(route('chat-conversations.lists'))
            ->assertOk()
            ->assertJsonPath('0.key', 'whatsapp')
            ->assertJsonPath('0.connection.status', 'not_configured')
            ->assertJsonPath('1.key', 'messenger')
            ->assertJsonPath('1.unread_conversations', 2)
            ->assertJsonPath('1.connection', ['status' => 'disconnected', 'error' => 'Application has been deleted.'])
            ->assertJsonPath('2.unread_conversations', 0)
            ->assertJsonPath('2.connection.status', 'connected');
    }

    public function test_it_lists_the_approved_whatsapp_templates_after_a_sync(): void
    {
        config(['services.whatsapp.business_account_id' => 'wa-business']);
        Http::fake(['*/wa-business/message_templates' => Http::response(['data' => [
            ['id' => '1', 'name' => 'order_update', 'language' => 'en_US', 'status' => 'APPROVED'],
            ['id' => '2', 'name' => 'draft', 'language' => 'en_US', 'status' => 'REJECTED'],
        ]])]);
        Sanctum::actingAs($this->createAdmin());

        $this->postJson(route('whatsapp-templates.sync'))->assertOk();

        $this->getJson(route('whatsapp-templates.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'order_update');
    }

    public function test_the_inbox_needs_its_permissions(): void
    {
        $conversation = $this->createConversation();
        $message = $this->createMessage($conversation, ['direction' => 'outbound', 'status' => 'failed']);
        Sanctum::actingAs($this->createAgent('view_products'));

        $this->getJson(route('chat-conversations.lists'))->assertForbidden();
        $this->postJson(route('chat-messages.show', $conversation))->assertForbidden();
        $this->postJson(route('chat-messages.create', $message))->assertForbidden();
    }
}
