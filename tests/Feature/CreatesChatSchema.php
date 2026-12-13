<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permission\Permission;
use App\Models\Pos\Chat\ChatConversation;
use App\Models\Pos\Chat\ChatMessage;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesChatSchema
{
    protected function createChatSchema(): void
    {
        config(['broadcasting.default' => 'null']);

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('user_id');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('label')->nullable();
            $table->string('group_name')->nullable();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id');
            $table->foreignId('role_id');
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->text('profile_picture')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('channel');
            $table->foreignId('contact_id')->nullable();
            $table->foreignId('tenant_id')->nullable();
            $table->string('external_id')->unique();
            $table->string('profile_name')->nullable();
            $table->foreignId('assigned_agent_id')->nullable();
            $table->foreignId('assigned_team_id')->nullable();
            $table->string('status')->default('open');
            $table->string('priority')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_customer_message_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id');
            $table->foreignId('reply_to_message_id')->nullable();
            $table->string('direction');
            $table->string('external_message_id')->nullable()->unique();
            $table->string('type')->default('text');
            $table->text('body')->nullable();
            $table->string('media_id')->nullable();
            $table->text('media_url')->nullable();
            $table->string('media_mime_type')->nullable();
            $table->string('template_name')->nullable();
            $table->string('status')->default('queued');
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('sender_user_id')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_conversation_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id');
            $table->foreignId('agent_id')->nullable();
            $table->string('action');
            $table->foreignId('performed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('wa_template_id')->nullable()->unique();
            $table->string('name');
            $table->string('language')->default('en_US');
            $table->string('category')->nullable();
            $table->string('status')->default('pending');
            $table->json('components')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_labels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('color')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_conversation_label', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id');
            $table->foreignId('label_id');
            $table->timestamps();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createConversation(array $attributes = []): ChatConversation
    {
        return ChatConversation::query()->create([
            'channel' => 'messenger',
            'external_id' => 'customer-1',
            'profile_name' => 'Rahim',
            'status' => 'open',
            'last_message_at' => now(),
            'last_customer_message_at' => now(),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createMessage(ChatConversation $conversation, array $attributes = []): ChatMessage
    {
        return $conversation->messages()->create([
            'direction' => 'inbound',
            'type' => 'text',
            'body' => 'Is this available?',
            'status' => 'received',
            'external_message_id' => 'mid-question',
            ...$attributes,
        ]);
    }

    protected function createAgent(string ...$permissionNames): User
    {
        $role = Role::query()->create(['name' => fake()->unique()->word()]);

        foreach ($permissionNames as $permissionName) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permissionName]));
        }

        return $this->createUserWithRole($role);
    }

    protected function createAdmin(): User
    {
        return $this->createUserWithRole(
            Role::query()->create(['name' => 'Admin', 'is_admin' => true, 'is_default' => true])
        );
    }

    private function createUserWithRole(Role $role): User
    {
        $user = User::query()->forceCreate([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'secret',
        ]);
        $user->roles()->attach($role);

        return $user;
    }
}
