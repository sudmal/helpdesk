<?php

namespace Tests\Feature;

use App\Models\{Role, Ticket, TicketStatus, TicketType, User};
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PrivateAttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_attachment_is_readable_via_web_and_expiring_mobile_link(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
        $admin = User::whereHas('role', fn($q) => $q->where('slug', 'admin'))->firstOrFail();
        $technician = User::factory()->create(['role_id' => Role::where('slug', 'technician')->value('id')]);
        $ticket = Ticket::create([
            'number' => 'T-ATTACHMENT-TEST',
            'type_id' => TicketType::firstOrFail()->id,
            'status_id' => TicketStatus::where('slug', 'new')->firstOrFail()->id,
            'description' => 'Private attachment test',
            'priority' => 'normal',
            'created_by' => $admin->id,
        ]);

        $attachment = app(TicketService::class)->storeAttachment(
            $ticket, UploadedFile::fake()->createWithContent('fixture.pdf', "%PDF-1.4\n%%EOF"), $admin
        );

        Storage::disk('local')->assertExists($attachment->stored_path);
        Storage::disk('public')->assertMissing($attachment->stored_path);
        $mobile = $attachment->mobileUrl($admin);

        $this->get($attachment->url)->assertRedirect(route('login'));
        $this->get(route('attachments.mobile-content', $attachment))->assertForbidden();
        $this->get($mobile)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $expired = URL::temporarySignedRoute('attachments.mobile-content', now()->subMinute(), [
            'attachment' => $attachment->id, 'viewer' => $admin->id,
        ]);
        $this->get($expired)->assertForbidden();

        $this->actingAs($technician)->get($attachment->url)->assertForbidden();
        $this->get($attachment->mobileUrl($technician))->assertForbidden();
        $this->actingAs($admin)->get($attachment->url)->assertOk();
        $this->get(route('attachments.download', $attachment))->assertDownload('fixture.pdf');
    }

    public function test_pbx_retains_a_valid_recording_upload(): void
    {
        Storage::fake('local');
        config(['services.pbx.token' => 'synthetic-recording-test']);
        $samples = str_repeat("\0", 1600);
        $wav = 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            .'data'.pack('V', strlen($samples)).$samples;
        $id = 'synthetic-recording-test';
        $this->withToken('synthetic-recording-test')->post('/api/pbx/recording', [
            'file' => UploadedFile::fake()->createWithContent('fixture.wav', $wav),
            'uniqueid' => $id,
            'phone' => '79990000000',
            'started_at' => '2026-12-12 16:00:00',
            'duration' => 1,
        ])->assertOk()->assertExactJson(['status' => 'ok']);
        Storage::disk('local')->assertExists("recordings/2026/12/12/{$id}.mp3");
    }
}
