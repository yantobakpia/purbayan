<?php

namespace Tests\Feature;

use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Booking;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        return $admin;
    }

    private function userWithRole(string $role, array $permissions = []): User
    {
        $role = Role::findOrCreate($role);

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $role->syncPermissions($permissions);

        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * Admin dashboard widgets only (AccountWidget is always visible).
     *
     * @return array<class-string>
     */
    private function visibleDataWidgets(): array
    {
        return array_values(array_filter(
            Livewire::test(\App\Filament\Pages\Dashboard::class)->instance()->getVisibleWidgets(),
            fn (string $widget) => $widget !== \Filament\Widgets\AccountWidget::class,
        ));
    }

    public function test_admin_creates_role_with_permissions(): void
    {
        $this->admin();

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Sekretaris',
                'description' => 'Mengelola surat dan jadwal',
                'permissions_dashboard' => ['dashboard.view'],
                'permissions_peminjaman' => ['peminjaman.view', 'peminjaman.approve'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::findByName('Sekretaris');

        $this->assertSame('Mengelola surat dan jadwal', $role->description);
        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'peminjaman.view', 'peminjaman.approve'],
            $role->permissions()->pluck('name')->all()
        );
    }

    public function test_editing_role_permissions_applies_to_users_immediately(): void
    {
        $this->admin();
        $staff = $this->userWithRole('Petugas Ruangan', ['ruangan.view']);
        $role = Role::findByName('Petugas Ruangan');

        $this->assertFalse($staff->fresh()->can('ruangan.update'));

        Livewire::test(EditRole::class, ['record' => $role->getKey()])
            ->assertFormSet([
                'name' => 'Petugas Ruangan',
                'permissions_ruangan' => ['ruangan.view'],
            ])
            ->fillForm([
                'permissions_ruangan' => ['ruangan.view', 'ruangan.update'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($staff->fresh()->can('ruangan.update'));
    }

    public function test_admin_role_cannot_be_deleted_or_stripped(): void
    {
        $this->admin();
        $adminRole = Role::findByName('Admin');

        Livewire::test(EditRole::class, ['record' => $adminRole->getKey()])
            ->fillForm(['permissions_dashboard' => []])
            ->call('save');

        $this->assertSame(
            count(\App\Support\PermissionRegistry::all()),
            $adminRole->fresh()->permissions()->count()
        );

        $this->assertFalse(\App\Filament\Resources\RoleResource::canDelete($adminRole));
    }

    public function test_user_role_cannot_be_deleted(): void
    {
        $this->admin();

        $this->assertFalse(\App\Filament\Resources\RoleResource::canDelete(Role::findByName('User')));
    }

    public function test_role_without_permission_gets_403_on_resource_page(): void
    {
        $staff = $this->userWithRole('Petugas Ruangan', ['ruangan.view']);
        $this->actingAs($staff);

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/roles')->assertForbidden();
        $this->get('/admin/rooms')->assertOk();
    }

    public function test_forged_action_without_permission_does_nothing(): void
    {
        $victim = User::factory()->create(['name' => 'Korban']);
        $staff = $this->userWithRole('Petugas Ruangan', ['pengguna.view']);
        $this->actingAs($staff);

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('toggle_admin', $victim)
            ->call('mountTableAction', 'toggle_admin', (string) $victim->getKey())
            ->call('callMountedTableAction');

        $this->assertFalse($victim->fresh()->is_admin);
    }

    public function test_user_with_permission_can_toggle_admin(): void
    {
        $victim = User::factory()->create(['name' => 'Korban']);
        $staff = $this->userWithRole('Petugas Ruangan', ['pengguna.view', 'pengguna.toggle-admin']);
        $this->actingAs($staff);

        Livewire::test(ListUsers::class)
            ->callTableAction('toggle_admin', $victim);

        $this->assertTrue($victim->fresh()->is_admin);
    }

    public function test_built_in_admin_always_has_full_access_without_seeded_permissions(): void
    {
        Permission::query()->delete();
        Role::query()->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        $this->get('/admin/users')->assertOk();
        $this->get('/admin/roles')->assertOk();
        $this->get('/admin/rooms')->assertOk();
        $this->assertTrue($admin->can('pengguna.toggle-admin'));
    }

    public function test_saving_role_creates_missing_permissions_on_demand(): void
    {
        $this->admin();

        Permission::query()->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Petugas Ruangan',
                'permissions_dashboard' => ['dashboard.view'],
                'permissions_peminjaman' => ['peminjaman.view'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Permission::query()->where('name', 'dashboard.view')->exists());
        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'peminjaman.view'],
            Role::findByName('Petugas Ruangan')->permissions()->pluck('name')->all()
        );
    }

    public function test_booking_notification_reaches_role_with_approve_permission(): void
    {
        $room = \App\Models\Room::create(['name' => 'Ruang Rapat', 'capacity' => 10]);

        $admin = $this->admin();
        $approver = $this->userWithRole('Sekretaris', ['peminjaman.view', 'peminjaman.approve']);
        $viewer = $this->userWithRole('Petugas Ruangan', ['peminjaman.view']);

        Booking::create([
            'room_id' => $room->id,
            'renter_name' => 'Budi',
            'renter_phone' => '081234567890',
            'department' => 'Umum',
            'date' => today()->format('Y-m-d'),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'purpose' => 'Rapat',
            'status' => 'pending',
        ]);

        $this->assertSame(1, $approver->fresh()->notifications()->count());
        $this->assertSame(0, $viewer->fresh()->notifications()->count());
        $this->assertSame(1, $admin->fresh()->notifications()->count());
    }

    public function test_role_view_modal_lists_member_accounts(): void
    {
        $this->admin();

        $sekretaris = $this->userWithRole('Sekretaris', ['dashboard.view', 'peminjaman.view']);

        $second = User::factory()->create(['is_admin' => false]);
        $second->assignRole(Role::findByName('Sekretaris'));

        $other = $this->userWithRole('Petugas Ruangan', ['ruangan.view']);

        $role = Role::findByName('Sekretaris');

        $html = view('filament.role-detail', ['role' => $role->loadMissing('permissions')])->render();

        $this->assertStringContainsString($sekretaris->email, $html);
        $this->assertStringNotContainsString($other->email, $html);
        // Nama grup tampil sebagai judul, jadi label item tidak mengulanginya.
        $this->assertStringContainsString('<span>Melihat</span>', $html);
        $this->assertStringNotContainsString('Melihat dashboard', $html);
        $this->assertStringNotContainsString('Melihat peminjaman', $html);
        $this->assertStringNotContainsString('Menghapus ruangan', $html);
        $this->assertSame(2, $role->users()->count());
    }

    public function test_role_editor_without_permission_manage_cannot_change_matrix(): void
    {
        $this->admin();
        $role = Role::findOrCreate('Sekretaris');
        $role->syncPermissions([Permission::findOrCreate('dashboard.view')]);

        $editor = $this->userWithRole('Editor Role', ['role.view', 'role.update']);
        $this->actingAs($editor);

        Livewire::test(EditRole::class, ['record' => $role->getKey()])
            ->fillForm(['permissions_dashboard' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['dashboard.view'], $role->fresh()->permissions()->pluck('name')->all());
    }

    public function test_dashboard_widgets_are_scoped_by_permission(): void
    {
        $onlyDashboard = $this->userWithRole('Tanpa Data', ['dashboard.view']);
        $this->actingAs($onlyDashboard);

        $this->get('/admin')->assertOk();
        $this->assertSame([], $this->visibleDataWidgets());

        $bookingViewer = $this->userWithRole('Pemantau Peminjaman', ['dashboard.view', 'peminjaman.view']);
        $this->actingAs($bookingViewer);

        $visible = $this->visibleDataWidgets();

        $this->assertContains(\App\Filament\Widgets\BookingsTrendChart::class, $visible);
        $this->assertContains(\App\Filament\Widgets\StatsOverview::class, $visible);
        $this->assertNotContains(\App\Filament\Widgets\MostBookedRoomsChart::class, $visible);
        $this->assertNotContains(\App\Filament\Widgets\MostBookedRoomsWidget::class, $visible);

        $this->actingAs($this->admin());

        $this->assertEqualsCanonicalizing(
            [
                \App\Filament\Widgets\StatsOverview::class,
                \App\Filament\Widgets\MostBookedRoomsWidget::class,
                \App\Filament\Widgets\MostBookedRoomsChart::class,
                \App\Filament\Widgets\BookingsTrendChart::class,
            ],
            $this->visibleDataWidgets()
        );
    }

    public function test_dashboard_requires_permission(): void
    {
        $staff = $this->userWithRole('Petugas Ruangan', ['ruangan.view', 'dashboard.view']);
        $staff->roles()->first()->syncPermissions(['ruangan.view']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($staff->fresh());

        $this->get('/admin/rooms')->assertOk();
        $this->get('/admin')->assertForbidden();
    }

    public function test_welcome_navbar_shows_dashboard_tab_named_after_role(): void
    {
        $this->actingAs($this->userWithRole('Tanpa Dashboard', ['ruangan.view']));
        $this->get('/')->assertOk()->assertDontSee('Dashboard Admin');

        $sekretaris = $this->userWithRole('Sekretaris', ['dashboard.view']);
        $this->actingAs($sekretaris);

        $this->assertSame('Dashboard Sekretaris', $sekretaris->adminDashboardLabel());

        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('Dashboard Sekretaris');
        $response->assertDontSee('Dashboard Admin');

        $this->actingAs($this->admin());
        $this->assertSame('Dashboard Admin', auth()->user()->adminDashboardLabel());
        $this->get('/')->assertOk()->assertSee('Dashboard Admin');
    }

    public function test_welcome_navbar_hides_dashboard_tab_without_dashboard_permission(): void
    {
        $staff = $this->userWithRole('Petugas Ruangan', ['ruangan.view']);
        $this->actingAs($staff);

        $this->assertNull($staff->adminDashboardLabel());

        $this->get('/')->assertOk()->assertDontSee('/admin');
    }

    public function test_plain_user_still_cannot_enter_admin_panel(): void
    {
        $plain = User::factory()->create(['is_admin' => false]);
        $this->actingAs($plain);

        $this->get('/admin')->assertForbidden();
        $this->assertFalse($plain->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($plain->canAccessPanel(Filament::getPanel('user')));
    }
}
