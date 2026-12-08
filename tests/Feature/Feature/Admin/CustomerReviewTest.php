<?php

namespace Tests\Feature\Feature\Admin;

use App\Models\AccountReview;
use App\Models\AdminAuditLog;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class CustomerReviewTest extends TestCase
{

     use RefreshDatabase;

     protected function setUp(): void
     {
         parent::setUp();

         Role::findOrCreate('admin', 'web');
         Role::findOrCreate('customer', 'web');

         foreach ([
             'customers.approve',
             'customers.reject',
             'customers.view',
         ] as $permission) {
             Permission::findOrCreate($permission, 'web');
         }

         Role::findByName('admin', 'web')->givePermissionTo([
             'customers.approve',
             'customers.reject',
             'customers.view',
         ]);
     }

     private function createCustomer(): User
     {
         $customer = User::factory()->create([
             'account_status' => 'pending',
         ]);

         $customer->assignRole('customer');

         CustomerProfile::create([
             'user_id' => $customer->id,
             'residential_address' => 'Test Address',
             'city' => 'Accra',
             'region' => 'Greater Accra',
             'kyc_status' => 'unverified',
         ]);

         return $customer;
     }

     public function test_admin_can_approve_pending_customer(): void
     {
         Notification::fake();

         $admin = User::factory()->create();
         $admin->assignRole('admin');

         $customer = $this->createCustomer();

         $this->actingAs($admin)
             ->patch(route('admin.customers.approve', $customer))
             ->assertRedirect();

         $this->assertDatabaseHas('users', [
             'id' => $customer->id,
             'account_status' => 'approved',
             'account_approved_by' => $admin->id,
         ]);

         $this->assertDatabaseHas('account_reviews', [
             'user_id' => $customer->id,
             'reviewed_by' => $admin->id,
             'previous_status' => 'pending',
             'new_status' => 'approved',
         ]);

         $this->assertDatabaseHas('admin_audit_logs', [
             'actor_id' => $admin->id,
             'subject_user_id' => $customer->id,
             'action' => 'customer.account.reviewed',
         ]);

         Notification::assertSentTo(
             $customer,
             \App\Notifications\CustomerReviewNotification::class
         );
     }

     public function test_customer_cannot_approve_an_account(): void
     {
         $customer = $this->createCustomer();
         $otherCustomer = $this->createCustomer();

         $this->actingAs($customer)
             ->patch(route('admin.customers.approve', $otherCustomer))
             ->assertForbidden();

         $this->assertDatabaseHas('users', [
             'id' => $otherCustomer->id,
             'account_status' => 'pending',
         ]);
     }

     public function test_approved_account_cannot_be_approved_twice(): void
     {
         $admin = User::factory()->create();
         $admin->assignRole('admin');

         $customer = $this->createCustomer();

         $this->actingAs($admin)
             ->patch(route('admin.customers.approve', $customer))
             ->assertRedirect();

         $this->actingAs($admin)
             ->patch(route('admin.customers.approve', $customer))
             ->assertStatus(409);

         $this->assertSame(
             1,
             AccountReview::where('user_id', $customer->id)->count()
         );

         $this->assertSame(
             1,
             AdminAuditLog::where(
                 'subject_user_id',
                 $customer->id
             )->count()
         );
     }

     public function test_rejection_requires_a_reason(): void
     {
         $admin = User::factory()->create();
         $admin->assignRole('admin');

         $customer = $this->createCustomer();

         $this->actingAs($admin)
             ->patch(route('admin.customers.reject', $customer), [
                 'reason' => '',
             ])
             ->assertSessionHasErrors('reason');

         $this->assertDatabaseHas('users', [
             'id' => $customer->id,
             'account_status' => 'pending',
         ]);
     }


}
