<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperationalDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(
        array $permissions = []
    ): User {

        $admin = User::factory()->create([
            'is_active' => true,
            'email_verified_at' => now(),
            'account_status' => 'approved',
            'must_change_password' => false,
        ]);

        $admin->assignRole(
            Role::findOrCreate('admin', 'web')
        );

        foreach ($permissions as $permission) {

            $admin->givePermissionTo(
                Permission::findOrCreate(
                    $permission,
                    'web'
                )
            );
        }

        return $admin;
    }

    private function customer(): User
    {
        $customer = User::factory()->create([
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $customer->assignRole(
            Role::findOrCreate('customer', 'web')
        );

        return $customer;
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_customer_cannot_access_dashboard(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_requires_dashboard_permission(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_authorized_admin_can_view_dashboard(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
            'customers.view',
            'savings-challenges.view',
            'payments.view',
            'finance.customer-balances.view',
            'finance.ledger.view',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('admin.dashboard')
            ->assertViewHas('dashboard');
    }

    public function test_customer_statistics_exclude_admins(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
            'customers.view',
        ]);

        $this->customer();
        $this->customer();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas(
                'dashboard',
                fn ($data) =>
                    $data['customers']['total_customers'] === 2
            );
    }

    public function test_restricted_admin_does_not_receive_financial_data(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas(
                'dashboard',
                fn ($data) =>
                    $data['liability'] === null
                    && $data['contributions'] === null
                    && $data['payments'] === null
            );
    }

    public function test_empty_ledger_returns_zero_liability(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
            'finance.customer-balances.view',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas(
                'dashboard',
                fn ($data) =>
                    $data['liability'] === '0.00'
            );
    }

    public function test_invalid_reporting_period_is_rejected(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->get(route('admin.dashboard', [
                'period' => 'invalid',
            ]))
            ->assertSessionHasErrors('period');
    }

    public function test_custom_reporting_range_is_limited(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->get(route('admin.dashboard', [
                'period' => 'custom',
                'from' => now()->subYears(2)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertSessionHasErrors('from');
    }

    public function test_seven_day_chart_has_seven_buckets(): void
    {
        $admin = $this->administrator([
            'admin.dashboard.view',
            'finance.ledger.view',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', [
                'period' => '7_days',
            ]))
            ->assertOk()
            ->assertViewHas(
                'dashboard',
                fn ($data) =>
                    count($data['contributions']['chart']) === 7
            );
    }
}
