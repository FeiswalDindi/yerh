<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CertificateDeliveryUpdated;
use App\Notifications\CohortWaitlistConfirmed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class CohortAndCertificateDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_cohort_waitlist_stores_signup_sends_confirmation_email_and_is_admin_visible(): void
    {
        Notification::fake();

        $institutionId = DB::table('institutions')->insertGetId([
            'slug' => 'nakuru-box',
            'name' => 'Nakuru BOX',
            'kind' => 'hub',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/incubation/cohort-waitlist', [
            'cohort_key' => 'hub-scaleup-2026',
            'cohort_title' => 'Hub Scale-Up Cohort',
            'institution_slug' => 'nakuru-box',
            'name' => 'Wanjiku Kamau',
            'email' => 'WANJIKU@example.test',
            'notes' => 'AgriTech prototype ready',
        ])->assertCreated()
            ->assertJsonPath('data.already_registered', false);

        $this->assertDatabaseHas('cohort_waitlist_signups', [
            'cohort_key' => 'hub-scaleup-2026',
            'institution_id' => $institutionId,
            'email' => 'wanjiku@example.test',
        ]);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            CohortWaitlistConfirmed::class,
            fn ($notification, $channels, $notifiable) => ($notifiable->routes['mail'] ?? null) === 'wanjiku@example.test'
        );

        // Repeat registration updates cleanly without duplicate row
        $this->postJson('/api/v1/incubation/cohort-waitlist', [
            'cohort_key' => 'hub-scaleup-2026',
            'cohort_title' => 'Hub Scale-Up Cohort',
            'name' => 'Wanjiku Kamau',
            'email' => 'wanjiku@example.test',
        ])->assertCreated()
            ->assertJsonPath('data.already_registered', true);
        $this->assertDatabaseCount('cohort_waitlist_signups', 1);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->getJson('/api/v1/workspace/cohort-waitlist')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'wanjiku@example.test');
    }

    public function test_enrolled_learner_requests_physical_certificate_and_admin_prints_and_dispatches(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $learner = User::factory()->create(['role' => 'entrepreneur', 'email' => 'founder@example.test']);

        $courseId = DB::table('learning_courses')->insertGetId([
            'slug' => 'venture-foundations',
            'title' => 'Venture Foundations',
            'description' => 'Core venture course',
            'level' => 'Beginner',
            'price' => 0,
            'discount' => 0,
            'royalty_rate' => 0,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $enrolmentId = DB::table('learning_enrolments')->insertGetId([
            'course_id' => $courseId,
            'learner_id' => $learner->id,
            'price_paid' => 0,
            'royalty_rate' => 0,
            'payment_status' => 'confirmed',
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = $this->actingAs($learner)->postJson('/api/v1/learning/courses/venture-foundations/certificate-delivery', [
            'recipient_name' => 'Brian Otieno',
            'phone' => '+254712345678',
            'county' => 'Nairobi',
            'town_city' => 'Westlands',
            'delivery_address' => 'Woodvale Grove, Building 14',
            'postal_code' => '00100',
            'delivery_notes' => 'Call on arrival at reception',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.county', 'Nairobi');

        $deliveryId = $created->json('data.id');
        $this->assertDatabaseHas('certificate_delivery_requests', [
            'id' => $deliveryId,
            'enrolment_id' => $enrolmentId,
            'recipient_name' => 'Brian Otieno',
        ]);

        // Course detail exposes delivery status to the learner
        $this->actingAs($learner)->getJson('/api/v1/learning/courses/venture-foundations')
            ->assertOk()
            ->assertJsonPath('data.enrolment.delivery.status', 'requested');

        // Admin views queue, opens print sheet, and marks dispatched
        $this->actingAs($admin)->getJson('/api/v1/learning/certificate-deliveries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.course_title', 'Venture Foundations');

        $this->actingAs($admin)->get('/api/v1/learning/certificate-deliveries/'.$deliveryId.'/print-sheet')
            ->assertOk()
            ->assertSee('Brian Otieno')
            ->assertSee('Venture Foundations')
            ->assertSee('Woodvale Grove, Building 14');

        $this->actingAs($admin)->patchJson('/api/v1/learning/certificate-deliveries/'.$deliveryId, [
            'status' => 'dispatched',
            'courier_name' => 'G4S Courier',
            'tracking_number' => 'G4S-998811',
            'admin_notes' => 'Dispatched in rigid envelope',
        ])->assertOk()
            ->assertJsonPath('data.status', 'dispatched')
            ->assertJsonPath('data.courier_name', 'G4S Courier')
            ->assertJsonPath('data.tracking_number', 'G4S-998811');

        Notification::assertSentTo($learner, CertificateDeliveryUpdated::class);

        // Once dispatched, learner can no longer overwrite address
        $this->actingAs($learner)->postJson('/api/v1/learning/courses/venture-foundations/certificate-delivery', [
            'recipient_name' => 'Brian Otieno',
            'phone' => '+254712345678',
            'county' => 'Mombasa',
            'town_city' => 'Nyali',
            'delivery_address' => 'Links Road',
        ])->assertStatus(409);
    }
}
