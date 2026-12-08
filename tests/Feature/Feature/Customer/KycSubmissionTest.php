<?php

namespace Tests\Feature\Feature\Customer;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KycSubmissionTest extends TestCase
{

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
    }

    private function createCustomer(): User
    {
        $user = User::factory()->create([
            'account_status' => 'pending',
        ]);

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

    public function test_customer_can_submit_kyc_documents(): void
    {
        Storage::fake('local');

        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->post(route('customer.kyc.store'), [
                'ghana_card_number' => 'GHA-123456789-0',
                'ghana_card_front' =>
                    UploadedFile::fake()->image('front.jpg'),
                'ghana_card_back' =>
                    UploadedFile::fake()->image('back.jpg'),
                'consent' => '1',
            ])
            ->assertRedirect(route('customer.kyc.show'));

        $profile = $customer->customerProfile()->first();

        $this->assertSame('pending', $profile->kyc_status);

        $this->assertNotNull($profile->kyc_submission_id);
        $this->assertNotNull($profile->kyc_consented_at);

        $this->assertDatabaseCount('kyc_documents', 2);

        foreach ($profile->kycDocuments as $document) {
            Storage::disk('local')->assertExists(
                $document->storage_path
            );
        }
    }

    public function test_customer_cannot_submit_while_kyc_is_pending(): void
    {
        Storage::fake('local');

        $customer = $this->createCustomer();

        $customer->customerProfile->forceFill([
            'kyc_status' => 'pending',
        ])->save();

        $this->actingAs($customer)
            ->post(route('customer.kyc.store'), [
                'ghana_card_number' => 'GHA-123456789-0',
                'ghana_card_front' =>
                    UploadedFile::fake()->image('front.jpg'),
                'ghana_card_back' =>
                    UploadedFile::fake()->image('back.jpg'),
                'consent' => '1',
            ])
            ->assertSessionHasErrors('kyc');

        $this->assertDatabaseCount('kyc_documents', 0);
    }

    public function test_customer_cannot_submit_invalid_file_type(): void
    {
        Storage::fake('local');

        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->post(route('customer.kyc.store'), [
                'ghana_card_number' => 'GHA-123456789-0',
                'ghana_card_front' =>
                    UploadedFile::fake()->create(
                        'document.pdf',
                        100,
                        'application/pdf'
                    ),
                'ghana_card_back' =>
                    UploadedFile::fake()->image('back.jpg'),
                'consent' => '1',
            ])
            ->assertSessionHasErrors('ghana_card_front');

        $this->assertDatabaseCount('kyc_documents', 0);
    }


}
