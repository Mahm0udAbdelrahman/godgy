<?php

namespace Tests\Feature;

use App\Enums\UserTypeEnum;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Each dashboard account screen only reaches its own kind of account, deletions go
 * through POST/DELETE with an audit entry, and roles are kept through Spatie.
 */
class DashboardAccountsSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $assistant;

    private User $trainee;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, AdminSeeder::class]);
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);

        $this->admin = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();

        // An assistant who may only manage trainees
        $role = Role::create(['name' => 'trainee_desk', 'guard_name' => 'web']);
        $role->givePermissionTo(['trainees-index', 'trainees-show', 'trainees-update', 'trainees-delete']);
        $this->assistant = $this->account('Assistant', null);
        $this->assistant->assignRole($role);

        $this->trainee = $this->account('Trainee', UserTypeEnum::TRAINEE);
        $this->owner   = $this->account('Owner', UserTypeEnum::GYM);
    }

    private function account(string $name, ?UserTypeEnum $type): User
    {
        return User::create([
            'name' => $name, 'email' => strtolower($name) . '@x.test', 'password' => 'password',
            'type' => $type?->value, 'email_verified_at' => now(),
        ]);
    }

    public function test_the_get_delete_route_is_gone(): void
    {
        $this->actingAs($this->admin)->get("/admin/delete/user/{$this->assistant->id}")->assertNotFound();
        $this->assertNotSoftDeleted($this->assistant);
    }

    public function test_trainee_screen_cannot_read_edit_or_delete_other_kinds_of_account(): void
    {
        foreach ([$this->admin, $this->owner] as $other) {
            $this->actingAs($this->assistant)->get("/admin/trainees/{$other->id}")->assertNotFound();
            $this->actingAs($this->assistant)->get("/admin/trainees/{$other->id}/edit")->assertNotFound();
            $this->actingAs($this->assistant)->put("/admin/trainees/{$other->id}", [
                'name' => 'Hijacked', 'email' => 'hijack@x.test', 'password' => 'newpassword', 'password_confirmation' => 'newpassword', 'is_active' => 1,
            ])->assertNotFound();
            $this->actingAs($this->assistant)->delete("/admin/trainees/{$other->id}")->assertNotFound();
        }

        $this->assertNotSame('Hijacked', $this->admin->fresh()->name);
        $this->assertNotSoftDeleted($this->admin);
        $this->assertNotSoftDeleted($this->owner);
    }

    public function test_bulk_delete_only_touches_the_screens_own_accounts(): void
    {
        $token = $this->trainee->createToken('app')->plainTextToken;

        $this->actingAs($this->assistant)->post('/admin/trainees/bulk-delete', [
            'ids' => [$this->trainee->id, $this->admin->id, $this->owner->id, $this->assistant->id],
        ])->assertRedirect();

        $this->assertSoftDeleted($this->trainee);
        $this->assertNotSoftDeleted($this->admin);
        $this->assertNotSoftDeleted($this->owner);
        $this->assertNotSoftDeleted($this->assistant);

        // The deleted trainee is signed out of the app and the deletion is audited
        $this->assertSame(0, $this->trainee->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_deleted', 'auditable_id' => $this->trainee->id, 'user_id' => $this->assistant->id]);
    }

    public function test_admins_screen_skips_app_accounts_and_the_signed_in_admin(): void
    {
        $this->actingAs($this->admin)->post('/admin/users/bulk-delete', [
            'ids' => [$this->admin->id, $this->trainee->id, $this->assistant->id],
        ])->assertRedirect();

        $this->assertNotSoftDeleted($this->admin);
        $this->assertNotSoftDeleted($this->trainee);
        $this->assertSoftDeleted($this->assistant);
        $this->assertSame(0, $this->assistant->roles()->count());

        $this->actingAs($this->admin)->delete("/admin/users/{$this->admin->id}")->assertNotFound();
        $this->assertNotSoftDeleted($this->admin);
    }

    public function test_changing_an_admins_role_goes_through_spatie(): void
    {
        $other = Role::create(['name' => 'support', 'guard_name' => 'web']);

        $this->actingAs($this->admin)->put("/admin/users/{$this->assistant->id}", [
            'name' => 'Assistant', 'email' => 'assistant@x.test', 'role_id' => $other->id, 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['support'], $this->assistant->fresh()->getRoleNames()->all());
    }
}
