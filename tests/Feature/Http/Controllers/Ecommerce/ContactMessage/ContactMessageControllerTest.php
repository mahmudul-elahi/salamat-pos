<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Ecommerce\ContactMessage;

use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Contact form messages are written by the website APIs into `contact_us`; the POS lists,
 * reads and deletes them.
 */
class ContactMessageControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('active');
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

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
        });

        Schema::create('contact_us', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->text('subject')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('1');
            $table->timestamps();
            $table->softDeletes();
            $table->string('phone', 20)->nullable();
        });
    }

    public function test_returns_401_when_no_token_is_provided(): void
    {
        $this->getJson(route('contact_messages.index'))->assertUnauthorized();
    }

    public function test_returns_403_when_the_employee_cannot_view_contact_messages(): void
    {
        $this->signInEmployeeWithPermission('view_sell_device_requests');

        $this->getJson(route('contact_messages.index'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');
    }

    public function test_lists_messages_newest_first_and_filters_by_status(): void
    {
        $this->signInEmployeeWithPermission('view_contact_messages');
        $this->createMessage('Old question', '2');
        $this->createMessage('New question', '1');

        $this->getJson(route('contact_messages.index'))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.subject', 'New question')
            ->assertJsonPath('data.0.status_label', 'New')
            ->assertJsonPath('data.1.status_label', 'Read');

        $this->getJson(route('contact_messages.index', ['search' => '01711']))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.phone', '+8801711223344');

        $this->getJson(route('contact_messages.index', ['status' => '1']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.subject', 'New question');
    }

    public function test_opening_a_new_message_marks_it_read(): void
    {
        $this->signInEmployeeWithPermission('view_contact_messages');
        $id = $this->createMessage('Warranty question', '1');

        $this->getJson(route('contact_messages.show', $id))
            ->assertOk()
            ->assertJsonPath('message', 'Full message body')
            ->assertJsonPath('status_label', 'Read');

        $this->assertDatabaseHas('contact_us', ['id' => $id, 'status' => '2']);
    }

    public function test_marks_a_read_message_as_new_again(): void
    {
        $this->signInEmployeeWithPermission('update_contact_messages');
        $id = $this->createMessage('Warranty question', '2');

        $this->patchJson(route('contact_messages.update', $id), ['status' => '1'])->assertOk();

        $this->assertDatabaseHas('contact_us', ['id' => $id, 'status' => '1']);
    }

    public function test_rejects_an_unknown_status_with_422(): void
    {
        $this->signInEmployeeWithPermission('update_contact_messages');
        $id = $this->createMessage('Warranty question', '2');

        $this->patchJson(route('contact_messages.update', $id), ['status' => '9'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'The selected status is invalid.']);

        $this->assertDatabaseHas('contact_us', ['id' => $id, 'status' => '2']);
    }

    public function test_deleting_a_message_hides_it_from_the_list(): void
    {
        $this->signInEmployeeWithPermission('delete_contact_messages');
        $id = $this->createMessage('Spam', '1');

        $this->deleteJson(route('contact_messages.destroy', $id))->assertOk();

        $this->assertSoftDeleted('contact_us', ['id' => $id]);
    }

    private function signInEmployeeWithPermission(string $permissionName): void
    {
        $employee = User::query()->forceCreate([
            'name' => 'Employee',
            'email' => 'employee@example.test',
            'password' => 'secret',
        ]);

        $role = Role::query()->create(['name' => 'Support']);
        $role->permissions()->attach(Permission::query()->create(['name' => $permissionName]));

        $employee->roles()->attach($role);

        Sanctum::actingAs($employee);
    }

    private function createMessage(string $subject, string $status): int
    {
        return DB::table('contact_us')->insertGetId([
            'name' => 'Customer',
            'phone' => '+8801711223344',
            'email' => 'customer@example.test',
            'subject' => $subject,
            'message' => 'Full message body',
            'status' => $status,
            'created_at' => now(),
        ]);
    }
}
