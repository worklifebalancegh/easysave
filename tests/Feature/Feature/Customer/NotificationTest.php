<?php

namespace Tests\Feature\Feature\Customer;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Notifications\CustomerReviewNotification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    /**
     * A basic feature test example.
     */

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
    }

    private function createCustomer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('customer');

        CustomerProfile::create([
            'user_id' => $user->id,
            'residential_address' => 'Test Address',
            'city' => 'Accra',
            'region' => 'Greater Accra',
            'kyc_status' => 'unverified',
        ]);

        return $user;
    }

    public function test_customer_can_view_own_notifications(): void
    {
        $customer = $this->createCustomer();

        $customer->notify(
            new CustomerReviewNotification(
                'account',
                'approved'
            )
        );

        $this->actingAs($customer)
            ->get(route('customer.notifications.index'))
            ->assertOk()
            ->assertSee('Account Status Update');
    }

    public function test_customer_cannot_mark_another_customers_notification_as_read(): void
    {
        $first = $this->createCustomer();
        $second = $this->createCustomer();

        $first->notify(
            new CustomerReviewNotification(
                'account',
                'approved'
            )
        );

        $notification = $first->notifications()->firstOrFail();

        $this->actingAs($second)
            ->patch(
                route(
                    'customer.notifications.read',
                    $notification->id
                )
            )
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

}
