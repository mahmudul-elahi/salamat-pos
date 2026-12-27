<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What each person has read, muted, and which phones they use.
     */
    public function up(): void
    {
        Schema::create('feed_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->string('group_key', 40);
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'group_key']);
        });

        Schema::create('feed_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->unique()->constrained()->cascadeOnDelete();
            $table->json('muted_types')->nullable();
            $table->boolean('push_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('feed_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->string('token', 500);
            // Tokens are too long for a plain unique index.
            $table->char('token_hash', 64)->unique();
            $table->string('platform', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_devices');
        Schema::dropIfExists('feed_settings');
        Schema::dropIfExists('feed_reads');
    }
};
