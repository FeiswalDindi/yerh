<?php

namespace Tests\Feature;

use App\Domain\Schools\SchoolKind;
use App\Models\User;
use App\Notifications\SchoolInvitationSent;
use App\Notifications\SchoolPrincipalWelcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class IomadSchoolOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function configureFakeIomad(): void
    {
        config([
            'services.iomad.url' => 'https://schools.feiso.me',
            'services.iomad.token' => 'test-iomad-token',
            'services.iomad.base_domain' => 'feiso.me',
            'services.iomad.scheme' => 'https',
            'services.iomad.port' => '',
        ]);
    }

    public function test_admin_can_invite_primary_school_accept_with_mou_and_auto_provision_on_iomad(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->configureFakeIomad();

        $capturedFunctions = [];
        Http::fake(function (HttpRequest $request) use (&$capturedFunctions) {
            $data = $request->data();
            $fn = $data['wsfunction'] ?? '';
            $capturedFunctions[] = $fn;

            return match ($fn) {
                'block_iomad_company_admin_get_companies' => Http::response(['companies' => []], 200),
                'block_iomad_company_admin_create_companies' => Http::response([['id' => 42, 'name' => 'Makini Primary School']], 200),
                'block_iomad_company_admin_edit_companies' => Http::response(['status' => true], 200),
                'core_user_get_users_by_field' => Http::response([], 200),
                'core_user_create_users' => Http::response([['id' => 301, 'username' => 'head@makini.sc.ke']], 200),
                'block_iomad_company_admin_assign_users' => Http::response(['status' => true], 200),
                default => Http::response([], 200),
            };
        });

        $admin = User::factory()->create(['role' => 'admin']);

        // 1. Admin sends outbound email invitation to a Kenyan primary school.
        $inviteRes = $this->actingAs($admin)->postJson('/api/v1/workspace/school-invitations', [
            'school_name' => 'Makini Primary School',
            'kind' => 'primary-school',
            'email' => 'head@makini.sc.ke',
            'contact_name' => 'Mrs. Grace Njeri',
            'contact_phone' => '+254712345678',
            'preferred_subdomain' => 'makini',
            'note' => 'Welcome to YERH Holiday Homework.',
        ])->assertCreated();

        $inviteUrl = (string) $inviteRes->json('data.invite_url');
        $this->assertStringContainsString('/schools/invite/', $inviteUrl);
        $token = basename((string) parse_url($inviteUrl, PHP_URL_PATH));

        Notification::assertSentOnDemand(SchoolInvitationSent::class);

        // 2. School previews invitation publicly.
        $this->getJson("/api/v1/schools/invitations/{$token}")
            ->assertOk()
            ->assertJsonPath('data.school_name', 'Makini Primary School')
            ->assertJsonPath('data.kind', 'primary-school')
            ->assertJsonPath('data.preferred_subdomain', 'makini')
            ->assertJsonPath('data.valid', true);

        // 3. School accepts invitation with signed MOU PDF.
        $pdf = UploadedFile::fake()->create('signed-mou.pdf', 120, 'application/pdf');
        $acceptRes = $this->post("/api/v1/schools/invitations/{$token}/accept", [
            'school_name' => 'Makini Primary School',
            'kind' => 'primary-school',
            'contact_name' => 'Mrs. Grace Njeri',
            'contact_email' => 'head@makini.sc.ke',
            'contact_phone' => '+254712345678',
            'preferred_subdomain' => 'makini',
            'agreement_reference' => 'MOU-MAKINI-2026',
            'agreement' => $pdf,
        ], ['Accept' => 'application/json'])->assertCreated();

        $appId = (int) $acceptRes->json('data.application_id');
        $this->assertGreaterThan(0, $appId);

        // Duplicate acceptance is rejected.
        $this->post("/api/v1/schools/invitations/{$token}/accept", [
            'school_name' => 'Makini Primary School',
            'kind' => 'primary-school',
            'contact_name' => 'Mrs. Grace Njeri',
            'contact_email' => 'head@makini.sc.ke',
            'contact_phone' => '+254712345678',
        ], ['Accept' => 'application/json'])->assertStatus(409);

        // 4. Admin approves application and provisions IOMAD immediately.
        $reviewRes = $this->actingAs($admin)->postJson("/api/v1/workspace/institution-applications/{$appId}/review", [
            'decision' => 'approved',
            'activate' => true,
            'provision_iomad' => true,
            'subdomain' => 'makini',
        ])->assertOk();

        $reviewRes->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.institution_slug', 'makini-primary-school')
            ->assertJsonPath('data.iomad_provisioned', true)
            ->assertJsonPath('data.iomad_portal_url', 'https://makini.feiso.me');

        $this->assertNotEmpty($reviewRes->json('data.temporary_password'));
        $this->assertContains('block_iomad_company_admin_create_companies', $capturedFunctions);
        $this->assertContains('core_user_create_users', $capturedFunctions);
        $this->assertContains('block_iomad_company_admin_assign_users', $capturedFunctions);

        Notification::assertSentOnDemand(SchoolPrincipalWelcome::class);

        $school = DB::table('institutions')->where('slug', 'makini-primary-school')->first();
        $this->assertNotNull($school);
        $this->assertSame('primary-school', $school->kind);
        $this->assertSame(42, (int) $school->iomad_company_id);
        $this->assertSame('makini.feiso.me', $school->iomad_hostname);
        $this->assertSame('provisioned', $school->iomad_status);
        $this->assertSame('Mrs. Grace Njeri', $school->principal_name);
        $this->assertSame('0712345678', $school->principal_phone);
        $this->assertSame(301, (int) $school->principal_iomad_user_id);

        // Signed MOU document was copied into institution agreements.
        $this->assertDatabaseHas('institution_agreement_documents', [
            'institution_id' => $school->id,
            'reference' => 'MOU-MAKINI-2026',
        ]);
    }

    public function test_admin_can_add_high_school_upload_mou_provision_principal_and_sync_suspension(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->configureFakeIomad();

        $suspendCalls = [];
        Http::fake(function (HttpRequest $request) use (&$suspendCalls) {
            $data = $request->data();
            $fn = $data['wsfunction'] ?? '';

            if ($fn === 'block_iomad_company_admin_edit_companies') {
                $suspendCalls[] = $data['companies'][0] ?? [];

                return Http::response(['status' => true], 200);
            }

            return match ($fn) {
                'block_iomad_company_admin_get_companies' => Http::response(['companies' => []], 200),
                'block_iomad_company_admin_create_companies' => Http::response([['id' => 77]], 200),
                'core_user_get_users_by_field' => Http::response([], 200),
                'core_user_create_users' => Http::response([['id' => 512, 'username' => 'principal@alliance.sc.ke']], 200),
                'block_iomad_company_admin_assign_users' => Http::response(['status' => true], 200),
                default => Http::response([], 200),
            };
        });

        $admin = User::factory()->create(['role' => 'admin']);

        // 1. Admin creates high school directly in directory.
        $this->actingAs($admin)->postJson('/api/v1/workspace/institutions', [
            'name' => 'Alliance High School',
            'kind' => 'high-school',
            'iomad_subdomain' => 'alliance',
            'agreement_reference' => 'MOU-AHS-2026',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'alliance-high-school')
            ->assertJsonPath('data.iomad_subdomain', 'alliance')
            ->assertJsonPath('data.iomad_hostname', 'alliance.feiso.me');

        // 2. Admin uploads signed MOU PDF.
        $mouPdf = UploadedFile::fake()->create('alliance-mou.pdf', 90, 'application/pdf');
        $this->actingAs($admin)->post('/api/v1/workspace/institutions/alliance-high-school/agreements', [
            'reference' => 'Signed Deal MOU 2026',
            'document' => $mouPdf,
        ], ['Accept' => 'application/json'])->assertCreated();

        // 3. Admin adds Principal details & provisions IOMAD.
        $provision = $this->actingAs($admin)->postJson('/api/v1/workspace/institutions/alliance-high-school/iomad-provision', [
            'principal_name' => 'Mr. David Kariuki',
            'principal_email' => 'principal@alliance.sc.ke',
            'principal_phone' => '254722112233',
            'subdomain' => 'alliance',
            'provision' => true,
            'send_welcome_email' => true,
        ])->assertOk();

        $provision->assertJsonPath('data.provisioned', true)
            ->assertJsonPath('data.iomad_company_id', 77)
            ->assertJsonPath('data.portal_url', 'https://alliance.feiso.me')
            ->assertJsonPath('data.principal_phone', '0722112233')
            ->assertJsonPath('data.welcome_email_sent', true);

        // 4. Suspending & reactivating school in YERH syncs to IOMAD company.
        $this->actingAs($admin)->postJson('/api/v1/workspace/institutions/alliance-high-school/deactivate')
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->assertDatabaseHas('institutions', [
            'slug' => 'alliance-high-school',
            'iomad_status' => 'suspended',
        ]);

        $this->actingAs($admin)->postJson('/api/v1/workspace/institutions/alliance-high-school/activate')
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('institutions', [
            'slug' => 'alliance-high-school',
            'iomad_status' => 'provisioned',
        ]);

        $this->assertCount(2, $suspendCalls);
        $this->assertEquals(1, (int) $suspendCalls[0]['suspended']);
        $this->assertEquals(0, (int) $suspendCalls[1]['suspended']);
    }

    public function test_revoked_school_invitation_cannot_be_accepted_and_helpers_normalize_cleanly(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);

        $res = $this->actingAs($admin)->postJson('/api/v1/workspace/school-invitations', [
            'school_name' => 'Starehe Boys Centre',
            'kind' => 'high-school',
            'email' => 'director@starehe.sc.ke',
        ])->assertCreated();

        $id = (int) $res->json('data.id');
        $token = basename((string) parse_url((string) $res->json('data.invite_url'), PHP_URL_PATH));

        $this->actingAs($admin)->postJson("/api/v1/workspace/school-invitations/{$id}/revoke")
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->getJson("/api/v1/schools/invitations/{$token}")
            ->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.revoked', true);

        $this->postJson("/api/v1/schools/invitations/{$token}/accept", [
            'school_name' => 'Starehe Boys Centre',
            'kind' => 'high-school',
            'contact_name' => 'Director',
            'contact_email' => 'director@starehe.sc.ke',
            'contact_phone' => '0711223344',
        ])->assertStatus(410);

        $this->assertSame('0712345678', SchoolKind::normalizeKenyaPhone('+254 712 345 678'));
        $this->assertSame('0712345678', SchoolKind::normalizeKenyaPhone('254712345678'));
        $this->assertSame('0712345678', SchoolKind::normalizeKenyaPhone('712345678'));
        $this->assertSame('0112345678', SchoolKind::normalizeKenyaPhone('+254112345678'));
        $this->assertFalse(SchoolKind::isValidSubdomain('admin'));
        $this->assertFalse(SchoolKind::isValidSubdomain('schools'));
        $this->assertTrue(SchoolKind::isValidSubdomain('alliance-high'));
    }

    public function test_directory_normalizes_legacy_schools_subdomain_and_syncs_subdomain_updates_to_iomad(): void
    {
        $this->configureFakeIomad();

        $editCalls = [];
        Http::fake(function (HttpRequest $request) use (&$editCalls) {
            $data = $request->data();
            if (($data['wsfunction'] ?? '') === 'block_iomad_company_admin_edit_companies') {
                $editCalls[] = $data['companies'][0] ?? [];

                return Http::response(['status' => true], 200);
            }

            return Http::response([], 200);
        });

        $admin = User::factory()->create(['role' => 'admin']);
        DB::table('institutions')->insert([
            'slug' => 'nyamninia-secondary-school',
            'name' => 'Nyamninia Secondary School',
            'kind' => 'high-school',
            'status' => 'active',
            'iomad_company_id' => 1,
            'iomad_shortname' => 'nss',
            'iomad_subdomain' => 'nss',
            'iomad_hostname' => 'nss.schools.feiso.me',
            'iomad_status' => 'provisioned',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Directory should always present the clean active base domain (nss.feiso.me) even for legacy rows.
        $this->actingAs($admin)->getJson('/api/v1/workspace/institutions')
            ->assertOk()
            ->assertJsonPath('data.0.iomad_hostname', 'nss.feiso.me')
            ->assertJsonPath('data.0.iomad_portal_url', 'https://nss.feiso.me');

        // Editing the school subdomain also syncs the clean hostname to IOMAD.
        $this->actingAs($admin)->patchJson('/api/v1/workspace/institutions/nyamninia-secondary-school', [
            'iomad_subdomain' => 'nyamninia',
        ])->assertOk();

        $this->assertDatabaseHas('institutions', [
            'slug' => 'nyamninia-secondary-school',
            'iomad_subdomain' => 'nyamninia',
            'iomad_hostname' => 'nyamninia.feiso.me',
        ]);
        $this->assertCount(1, $editCalls);
        $this->assertSame('nyamninia.feiso.me', $editCalls[0]['hostname'] ?? null);
    }

    public function test_platform_admin_can_generate_signed_iomad_sso_launch_url_and_non_admins_are_blocked(): void
    {
        $this->configureFakeIomad();
        config(['services.iomad.sso_secret' => 'super-secret-iomad-sso-key']);

        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'entrepreneur']);

        DB::table('institutions')->insert([
            'slug' => 'nyamninia-secondary-school',
            'name' => 'Nyamninia Secondary School',
            'kind' => 'high-school',
            'status' => 'active',
            'iomad_company_id' => 1,
            'iomad_shortname' => 'nss',
            'iomad_subdomain' => 'nss',
            'iomad_hostname' => 'nss.feiso.me',
            'iomad_status' => 'provisioned',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Non-admins must never receive an IOMAD admin SSO token.
        $this->actingAs($student)->getJson('/api/v1/workspace/iomad/launch?format=json')
            ->assertForbidden();

        // Admin receives a valid HMAC-signed single-use SSO URL with pre-selected company & destination.
        $res = $this->actingAs($admin)
            ->getJson('/api/v1/workspace/iomad/launch?format=json&slug=nyamninia-secondary-school&dest=clone_blueprint')
            ->assertOk();

        $url = (string) $res->json('data.url');
        $this->assertStringStartsWith('https://schools.feiso.me/local/yerhschools/sso.php?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('payload', $query);
        $this->assertArrayHasKey('sig', $query);
        $this->assertSame(hash_hmac('sha256', (string) $query['payload'], 'super-secret-iomad-sso-key'), (string) $query['sig']);

        $padded = strtr((string) $query['payload'], '-_', '+/');
        $padded .= str_repeat('=', (4 - (strlen($padded) % 4)) % 4);
        $decoded = json_decode((string) base64_decode($padded, true), true);
        $this->assertTrue($decoded['admin']);
        $this->assertSame(1, $decoded['company_id']);
        $this->assertSame('clone_blueprint', $decoded['dest']);
    }
}
