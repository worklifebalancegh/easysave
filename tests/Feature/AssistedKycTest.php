<?php

namespace Tests\Feature;

use App\Models\AssistedKycSubmission;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\CustomerReviewService;
use App\Services\KycSubmissionService;
use Database\Seeders\AssistedKycPermissionSeeder;
use Database\Seeders\StaffPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssistedKycTest extends TestCase
{
    private string $original;
    private User $recorder;
    private User $reviewer;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = DB::getDefaultConnection();
        config(['database.connections.kyc_fixture' => ['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('kyc_fixture');
        DB::setDefaultConnection('kyc_fixture');
        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, phone TEXT UNIQUE, password TEXT, email_verified_at TEXT, is_active INTEGER, account_status TEXT, must_change_password INTEGER, staff_access_version TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER UNIQUE, ghana_card_number TEXT, kyc_status TEXT, kyc_submission_id TEXT, kyc_submitted_at TEXT, kyc_consented_at TEXT, kyc_verified_at TEXT, kyc_verified_by INTEGER, kyc_rejection_reason TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE profile_correction_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_profile_id INTEGER, status TEXT)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE role_has_permissions (permission_id INTEGER, role_id INTEGER, PRIMARY KEY(permission_id,role_id))',
            'CREATE TABLE model_has_roles (role_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(role_id,model_type,model_id))',
            'CREATE TABLE model_has_permissions (permission_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(permission_id,model_type,model_id))',
            'CREATE TABLE kyc_documents (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_profile_id INTEGER, submission_id TEXT, document_type TEXT, storage_disk TEXT, storage_path TEXT, mime_type TEXT, file_size INTEGER, sha256 TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE assisted_kyc_submissions (submission_id TEXT PRIMARY KEY, customer_profile_id INTEGER, recorded_by INTEGER, authorization_document_id INTEGER UNIQUE, authorization_version TEXT, authorization_recorded_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE admin_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_id INTEGER, subject_user_id INTEGER, entity_type TEXT, entity_id INTEGER, action TEXT, old_values TEXT, new_values TEXT, request_id TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE kyc_reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_profile_id INTEGER, reviewed_by INTEGER, submission_id TEXT, previous_status TEXT, new_status TEXT, reason TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('customer','web');
        Role::findOrCreate('admin','web');
        (new StaffPermissionSeeder())->run();
        // Exercise the upgrade of a role seeded by the previous phase.
        Role::findByName('customer_onboarding_officer','web')->syncPermissions(['customers.onboard']);
        (new AssistedKycPermissionSeeder())->run();
        $this->recorder = $this->user('recorder', ['staff','customer_onboarding_officer'], true);
        $this->reviewer = $this->user('reviewer', ['staff','customer_service_officer'], true);
        $this->customer = $this->user('customer', ['customer']);
        DB::table('customer_profiles')->insert(['user_id'=>$this->customer->id,'kyc_status'=>'unverified']);
        Storage::fake('local');
        Notification::fake();
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::purge('kyc_fixture');
        DB::setDefaultConnection($this->original);
        parent::tearDown();
    }

    private function user(string $name, array $roles, bool $managed = false): User
    {
        $user = new User();
        $user->forceFill(['name'=>$name,'email'=>$name.'@example.test','phone'=>'020000000'.(User::count()+1),
            'password'=>Hash::make('test-password-only'), 'email_verified_at'=>$name === 'customer' ? null : now(),
            'is_active'=>true,'account_status'=>'pending','must_change_password'=>false,
            'staff_access_version'=>$managed ? (string) Str::uuid() : null])->save();
        $user->assignRole($roles);
        return $user;
    }

    private function submit(User $actor, bool $assisted = true, bool $withAuthorization = true): string
    {
        $images = [
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNg+M8AAAICAQB7CYF4AAAAAElFTkSuQmCC',
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgYPgPAAEDAQAIicLsAAAAAElFTkSuQmCC',
        ];
        $files = [
            'ghana_card_front' => UploadedFile::fake()->createWithContent('front.png', base64_decode($images[0])),
            'ghana_card_back' => UploadedFile::fake()->createWithContent('back.png', base64_decode($images[1])),
        ];
        if ($assisted && $withAuthorization) {
            $files['kyc_authorization'] = UploadedFile::fake()->createWithContent('authorization.png', base64_decode($images[2]));
        }
        $request = Request::create('/test', 'POST', ['ghana_card_number'=>'GHA-000000000-0','consent'=>'1','kyc_status'=>'verified'], [], $files);
        $request->setUserResolver(fn () => $actor);
        return app(KycSubmissionService::class)->submit($request, $this->customer, $assisted);
    }

    public function test_assisted_submission_stays_pending_and_has_private_evidence_and_attribution(): void
    {
        self::assertTrue($this->recorder->can('kyc.submit-assisted'));
        self::assertFalse($this->recorder->can('kyc.review'));
        self::assertFalse($this->recorder->can('kyc.documents.view'));
        $id = $this->submit($this->recorder);
        $profile = $this->customer->customerProfile()->first();
        self::assertSame('pending', $profile->kyc_status);
        self::assertSame('GHA-000000000-0', $profile->ghana_card_number);
        self::assertNotSame('GHA-000000000-0', DB::table('customer_profiles')->value('ghana_card_number'));
        self::assertNull($profile->kyc_verified_by);
        self::assertFalse($this->customer->fresh()->hasVerifiedEmail());
        $record = AssistedKycSubmission::findOrFail($id);
        self::assertEquals($this->recorder->id, $record->recorded_by);
        self::assertSame('customer_authorization', $record->authorizationDocument->document_type);
        self::assertSame(3, KycDocument::count());
        foreach (KycDocument::all() as $doc) {
            Storage::disk('local')->assertExists($doc->storage_path);
            self::assertSame(hash('sha256', Storage::disk('local')->get($doc->storage_path)), $doc->sha256);
        }
        $this->assertDatabaseHas('admin_audit_logs', ['action'=>'customer.kyc.assisted_submitted','actor_id'=>$this->recorder->id,'subject_user_id'=>$this->customer->id]);
        self::assertStringNotContainsString('GHA-000000000-0', DB::table('admin_audit_logs')->value('new_values'));
    }

    public function test_missing_authorization_is_rejected_without_writes(): void
    {
        try {
            $this->submit($this->recorder, true, false);
            self::fail('Missing authorization accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('kyc_authorization', $e->errors());
            self::assertSame(0, KycDocument::count());
            self::assertSame('unverified', $this->customer->customerProfile()->first()->kyc_status);
        }
    }

    public function test_pending_submission_cannot_be_replaced(): void
    {
        $this->submit($this->recorder);
        try {
            $this->submit($this->recorder);
            self::fail('Pending submission replaced');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('kyc', $e->errors());
            self::assertSame(3, KycDocument::count());
        }
    }

    public function test_owner_who_records_cannot_review_even_with_all_permissions(): void
    {
        $owner = $this->user('owner', ['admin']);
        $id = $this->submit($owner);
        try {
            app(CustomerReviewService::class)->reviewKyc($this->customer, $owner, $id, 'verified');
            self::fail('Self review allowed');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
            self::assertStringContainsString('recorded this KYC submission', $e->getMessage());
        }
    }

    public function test_independent_reviewer_can_verify_intact_evidence(): void
    {
        $id = $this->submit($this->recorder);
        app(CustomerReviewService::class)->reviewKyc($this->customer, $this->reviewer, $id, 'verified');
        self::assertSame('verified', $this->customer->customerProfile()->first()->kyc_status);
        self::assertEquals($this->reviewer->id, $this->customer->customerProfile()->first()->kyc_verified_by);
    }

    public function test_changed_evidence_is_not_verifiable(): void
    {
        $id = $this->submit($this->recorder);
        $document = AssistedKycSubmission::findOrFail($id)->authorizationDocument;
        Storage::disk('local')->put($document->storage_path, 'changed file');
        try {
            app(CustomerReviewService::class)->reviewKyc($this->customer, $this->reviewer, $id, 'verified');
            self::fail('Changed evidence accepted');
        } catch (HttpException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame('pending', $this->customer->customerProfile()->first()->kyc_status);
        }
    }

    public function test_self_service_kyc_remains_supported_without_authorization_file(): void
    {
        $this->customer->forceFill(['email_verified_at'=>now()])->save();
        $this->submit($this->customer, false);
        self::assertSame(2, KycDocument::count());
        self::assertSame(0, AssistedKycSubmission::count());
        self::assertSame('pending', $this->customer->customerProfile()->first()->kyc_status);
    }
}
