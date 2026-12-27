<?php

use App\Models\Tenant\Tenant;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Everything the notification app shows. A message belongs to one group:
     * a shop's own group, the notification group or the history group.
     */
    public function up(): void
    {
        Schema::create('feed_messages', function (Blueprint $table) {
            $table->id();
            $table->string('group', 20);
            $table->string('type', 30);
            $table->foreignIdFor(Tenant::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(User::class, 'actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('body', 500)->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('direction', 3)->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('data')->nullable();
            // Stops a scheduled message from being posted twice.
            $table->string('dedupe_key', 100)->nullable()->unique();
            $table->timestamps();

            $table->index(['group', 'tenant_id', 'id'], 'feed_messages_group_tenant_index');
            $table->index(['group', 'actor_id', 'id'], 'feed_messages_group_actor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_messages');
    }
};
