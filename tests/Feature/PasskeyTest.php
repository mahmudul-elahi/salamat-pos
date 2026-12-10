<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['passkeys.relying_party.id' => 'business.example.test']);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('active');
            $table->string('timezone')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        (include database_path('migrations/2026_12_10_000001_create_passkeys_table.php'))->up();
    }

    private function user(array $attributes = []): User
    {
        return User::query()->forceCreate([
            'name' => 'Cashier One',
            'email' => 'cashier@example.test',
            'password' => Hash::make('secret-password'),
            'status' => 'active',
            ...$attributes,
        ]);
    }

    private function passkeyFor(User $user, string $name = 'My phone'): Passkey
    {
        // A passkey row without going through a real authenticator (the model
        // only accepts a verified credential when saving `data`).
        $id = DB::table('passkeys')->insertGetId([
            'authenticatable_id' => $user->id,
            'name' => $name,
            'credential_id' => 'cred-'.$name,
            'data' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Passkey::query()->findOrFail($id);
    }

    public function test_login_options_return_a_one_time_key_and_a_challenge_for_this_site(): void
    {
        $response = $this->postJson('/api/auth/passkey/options')->assertOk();

        $key = $response->json('result.key');
        $this->assertTrue(Cache::has("passkey-login:{$key}"));
        $this->assertSame('business.example.test', $response->json('result.options.rpId'));
        $this->assertSame('required', $response->json('result.options.userVerification'));
        $this->assertNotEmpty($response->json('result.options.challenge'));
    }

    public function test_login_with_an_unknown_or_expired_key_is_refused(): void
    {
        $this->postJson('/api/auth/passkey/login', [
            'key' => '0b9a3c1e-5d1f-4a1b-9c3e-2f7d8e6a4b10',
            'passkey' => '{}',
        ])->assertStatus(400)->assertJsonPath('message', 'The passkey request expired. Please try again.');
    }

    public function test_a_garbage_passkey_is_refused_and_the_challenge_cannot_be_reused(): void
    {
        $key = $this->postJson('/api/auth/passkey/options')->json('result.key');

        $this->postJson('/api/auth/passkey/login', ['key' => $key, 'passkey' => '{"id":"nope"}'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This passkey is not recognised. Sign in with your password instead.');

        $this->postJson('/api/auth/passkey/login', ['key' => $key, 'passkey' => '{"id":"nope"}'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'The passkey request expired. Please try again.');
    }

    public function test_a_verified_passkey_logs_the_user_in_with_a_token(): void
    {
        $user = $this->user();
        $passkey = $this->passkeyFor($user);

        $this->mock(FindPasskeyToAuthenticateAction::class)
            ->shouldReceive('execute')->once()->andReturn($passkey);

        $key = $this->postJson('/api/auth/passkey/options')->json('result.key');

        $response = $this->postJson('/api/auth/passkey/login', ['key' => $key, 'passkey' => '{"id":"x"}'])
            ->assertOk()
            ->assertJsonPath('message', 'Login successfully')
            ->assertJsonPath('result.user.id', $user->id);

        $this->assertNotEmpty($response->json('result.access_token'));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_an_inactive_user_cannot_log_in_with_a_passkey(): void
    {
        $user = $this->user(['status' => 'inactive']);

        $this->mock(FindPasskeyToAuthenticateAction::class)
            ->shouldReceive('execute')->once()->andReturn($this->passkeyFor($user));

        $key = $this->postJson('/api/auth/passkey/options')->json('result.key');

        $this->postJson('/api/auth/passkey/login', ['key' => $key, 'passkey' => '{"id":"x"}'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Your account is inactive. Please contact the administrator.');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_deleted_user_cannot_log_in_with_a_passkey(): void
    {
        $user = $this->user();
        $passkey = $this->passkeyFor($user);
        $user->delete();

        $this->mock(FindPasskeyToAuthenticateAction::class)
            ->shouldReceive('execute')->once()->andReturn($passkey->fresh());

        $key = $this->postJson('/api/auth/passkey/options')->json('result.key');

        $this->postJson('/api/auth/passkey/login', ['key' => $key, 'passkey' => '{"id":"x"}'])
            ->assertStatus(400);
    }

    public function test_password_login_still_returns_the_same_response(): void
    {
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertOk()
            ->assertJsonPath('message', 'Login successfully')
            ->assertJsonPath('result.user.id', $user->id)
            ->assertJsonStructure(['result' => ['access_token', 'user' => ['id', 'name', 'tenant']]]);
    }

    public function test_other_login_requests_do_not_use_up_the_password_login_limit(): void
    {
        $user = $this->user();

        foreach (range(1, 6) as $ignored) {
            $this->postJson('/api/auth/passkey/options')->assertOk();
        }

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertOk();
    }

    public function test_password_login_allows_five_attempts_a_minute(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/auth/login', ['email' => 'nobody@example.test', 'password' => 'x'])
                ->assertStatus(400);
        }

        $this->postJson('/api/auth/login', ['email' => 'nobody@example.test', 'password' => 'x'])
            ->assertStatus(429);
    }

    public function test_adding_a_passkey_requires_the_current_password(): void
    {
        Sanctum::actingAs($this->user());

        $this->postJson('/api/admin/passkeys/options', ['current_password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');
    }

    public function test_registration_options_identify_the_user_and_this_site(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/admin/passkeys/options', ['current_password' => 'secret-password'])
            ->assertOk();

        $this->assertSame('business.example.test', $response->json('result.rp.id'));
        $this->assertSame($user->email, $response->json('result.user.name'));
        $this->assertTrue(Cache::has("passkey-register:{$user->id}"));
    }

    public function test_saving_a_passkey_without_requesting_options_first_is_refused(): void
    {
        Sanctum::actingAs($this->user());

        $this->postJson('/api/admin/passkeys', ['name' => 'Phone', 'passkey' => '{}'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'The passkey request expired. Please try again.');
    }

    public function test_a_passkey_the_device_created_is_saved_with_its_name(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);

        $this->postJson('/api/admin/passkeys/options', ['current_password' => 'secret-password'])->assertOk();

        $this->mock(StorePasskeyAction::class)
            ->shouldReceive('execute')
            ->once()
            ->withArgs(fn ($who, $json, $options, $host, $extra) => $who->is($user)
                && $json === '{"id":"new"}'
                && $extra === ['name' => 'Counter PC'])
            ->andReturnUsing(fn () => $this->passkeyFor($user, 'Counter PC'));

        $this->postJson('/api/admin/passkeys', ['name' => ' Counter PC ', 'passkey' => '{"id":"new"}'])
            ->assertOk()
            ->assertJsonPath('result.name', 'Counter PC');
    }

    public function test_an_invalid_passkey_is_not_saved(): void
    {
        Sanctum::actingAs($this->user());

        $this->postJson('/api/admin/passkeys/options', ['current_password' => 'secret-password'])->assertOk();

        $this->postJson('/api/admin/passkeys', ['name' => 'Phone', 'passkey' => '{"id":"bad"}'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This passkey could not be saved. Please try again.');

        $this->assertSame(0, Passkey::query()->count());
    }

    public function test_users_see_rename_and_remove_only_their_own_passkeys(): void
    {
        $me = $this->user();
        $other = $this->user(['email' => 'other@example.test']);
        $mine = $this->passkeyFor($me, 'Mine');
        $theirs = $this->passkeyFor($other, 'Theirs');

        Sanctum::actingAs($me);

        $this->getJson('/api/admin/passkeys')
            ->assertOk()
            ->assertJsonCount(1, 'result')
            ->assertJsonPath('result.0.name', 'Mine')
            ->assertJsonMissingPath('result.0.data');

        $this->patchJson("/api/admin/passkeys/{$theirs->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/admin/passkeys/{$theirs->id}")->assertNotFound();

        $this->patchJson("/api/admin/passkeys/{$mine->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertSame('Renamed', $mine->fresh()->name);

        $this->deleteJson("/api/admin/passkeys/{$mine->id}")->assertOk();
        $this->assertNull($mine->fresh());
        $this->assertNotNull($theirs->fresh());
    }

    public function test_guests_cannot_manage_passkeys(): void
    {
        $this->getJson('/api/admin/passkeys')->assertUnauthorized();
        $this->postJson('/api/admin/passkeys/options')->assertUnauthorized();
    }

    #[\Override]
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
