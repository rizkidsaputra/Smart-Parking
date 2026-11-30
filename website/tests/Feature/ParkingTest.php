<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Parking;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParkingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['parking.device_token' => 'test-device-secret']);
        $this->travelTo(Carbon::parse('2026-10-26 12:00:00', 'Asia/Jakarta'));
    }

    private function student(array $data = []): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => 'student', 'nim' => '1301', 'uid' => '86:C9:10:4E', 'plate' => 'D 1234 AA', 'vehicle' => 'Vario', ...$data])->save();

        return $u;
    }

    private function device(): self
    {
        return $this->withToken('test-device-secret');
    }

    private function enter(): string
    {
        $id = $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'entry'])->assertOk()->json('transaction_id');
        $this->device()->postJson('/api/device/confirm', ['transaction_id' => $id, 'outcome' => 'passed'])->assertOk();

        return $id;
    }

    public function test_guest_redirected_and_device_requires_token(): void
    {
        $this->get('/')->assertRedirect('/area-parkir');
        $this->postJson('/api/device/heartbeat')->assertUnauthorized();
    }

    public function test_student_cannot_manage_users_or_capacity(): void
    {
        $u = $this->student();
        $this->actingAs($u)->get('/mahasiswa')->assertForbidden();
        $this->post('/pengaturan', ['capacity' => 10])->assertForbidden();
        $this->get('/')->assertOk()->assertSee('Kendaraan saya');
    }

    public function test_admin_pages_and_student_creation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/')->assertOk();
        $this->get('/mahasiswa')->assertOk();
        $this->get('/riwayat')->assertOk();
        $this->post('/mahasiswa', ['name' => 'Budi', 'nim' => '1234', 'email' => 'budi@example.test', 'uid' => '86:c9:10:4e', 'plate' => 'd 1234 aa', 'vehicle' => 'Vario', 'password' => 'strong-password', 'enabled' => 1])->assertRedirect('/mahasiswa');
        $this->assertDatabaseHas('users', ['nim' => '1234', 'uid' => '86:C9:10:4E', 'plate' => 'D 1234 AA', 'role' => 'student']);
    }

    public function test_entry_changes_capacity_only_after_sensor_and_duplicate_safe(): void
    {
        $this->student();
        $id = $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'entry'])->assertOk()->json('transaction_id');
        $this->assertDatabaseCount('parking_sessions', 0);
        $this->device()->postJson('/api/device/confirm', ['transaction_id' => $id, 'outcome' => 'passed'])->assertOk();
        $this->device()->postJson('/api/device/confirm', ['transaction_id' => $id, 'outcome' => 'passed'])->assertOk()->assertJson(['duplicate' => true]);
        $this->assertDatabaseCount('parking_sessions', 1);
    }

    public function test_duplicate_entry_and_exit_without_session_denied(): void
    {
        $this->student();
        $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'exit'])->assertUnprocessable();
        $this->enter();
        $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'entry'])->assertUnprocessable();
    }

    public function test_exit_is_confirmed_and_duration_preserved(): void
    {
        $this->student();
        $this->enter();
        $this->travel(1)->hours();
        $id = $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'exit'])->assertOk()->json('transaction_id');
        $this->device()->postJson('/api/device/confirm', ['transaction_id' => $id, 'outcome' => 'passed'])->assertOk();
        $this->assertEquals(0, DB::table('parking_sessions')->whereNull('exited_at')->count());
    }

    public function test_unknown_card_and_full_parking_rejected(): void
    {
        $this->student();
        $this->device()->postJson('/api/device/authorize', ['uid' => '00:00:00:00', 'direction' => 'entry'])->assertUnprocessable();
        DB::table('parking_settings')->update(['capacity' => 1]);
        $this->enter();
        $this->student(['nim' => '1302', 'uid' => '11:22:33:44', 'plate' => 'D 99 BB']);
        $this->device()->postJson('/api/device/authorize', ['uid' => '11:22:33:44', 'direction' => 'entry'])->assertUnprocessable();
    }

    public function test_cancel_and_expired_authorization_do_not_add_session(): void
    {
        $this->student();
        $id = app(Parking::class)->authorize('86:C9:10:4E', 'entry')['transaction_id'];
        $this->device()->postJson('/api/device/confirm', ['transaction_id' => $id, 'outcome' => 'cancelled'])->assertOk();
        $id = app(Parking::class)->authorize('86:C9:10:4E', 'entry')['transaction_id'];
        $this->travel(16)->seconds();
        $this->device()->postJson('/api/device/confirm', ['transaction_id' => $id, 'outcome' => 'passed'])->assertUnprocessable();
        $this->assertDatabaseCount('parking_sessions', 0);
    }

    public function test_shared_gate_locks_while_waiting(): void
    {
        $this->student();
        app(Parking::class)->authorize('86:C9:10:4E', 'entry');
        $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'entry'])->assertUnprocessable();
    }

    public function test_notices_at_22_are_unique_and_survive_midnight(): void
    {
        $u = $this->student();
        $this->enter();
        $this->travelTo(Carbon::parse('2026-10-26 21:59:00'));
        app(Parking::class)->notices();
        $this->assertDatabaseCount('parking_notices', 0);
        $this->travelTo(Carbon::parse('2026-10-26 22:00:00'));
        app(Parking::class)->notices();
        app(Parking::class)->notices();
        $this->assertDatabaseCount('parking_notices', 1);
        $this->travelTo(Carbon::parse('2026-10-27 01:00:00'));
        $this->actingAs($u)->get('/')->assertOk()->assertSee('Pengingat parkir malam')->assertSee('22.00 WIB');
        $this->assertDatabaseCount('parking_notices', 1);
    }

    public function test_student_only_sees_own_history_and_notices(): void
    {
        $this->student();
        $this->enter();
        $other = $this->student(['nim' => '1302', 'uid' => '11:22:33:44', 'plate' => 'D 99 BB']);
        $this->actingAs($other)->get('/riwayat')->assertOk()->assertDontSee('D 1234 AA');
    }

    public function test_disabled_account_loses_session_and_device_access(): void
    {
        $u = $this->student(['enabled' => false]);
        $this->actingAs($u)->get('/')->assertRedirect('/login');
        $this->device()->postJson('/api/device/authorize', ['uid' => '86:C9:10:4E', 'direction' => 'entry'])->assertUnprocessable();
    }

    public function test_real_login_and_logout(): void
    {
        $u = $this->student();
        $u->password = Hash::make('secret-password');
        $u->save();
        $this->post('/login', ['email' => $u->email, 'password' => 'secret-password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_can_reconcile_expired_pass_with_audit(): void
    {
        $this->student();
        $id = app(Parking::class)->authorize('86:C9:10:4E', 'entry')['transaction_id'];
        $this->travel(30)->seconds();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/perangkat')->assertOk();
        $this->post('/perangkat/'.$id.'/resolve', ['outcome' => 'passed', 'reason' => 'Petugas melihat kendaraan sudah masuk.'])->assertRedirect();
        $this->assertDatabaseCount('parking_sessions', 1);
        $this->assertDatabaseHas('parking_audits', ['admin_id' => $admin->id, 'action' => 'resolve_passed']);
    }

    public function test_manual_exit_requires_admin_and_is_audited(): void
    {
        $u = $this->student();
        $this->enter();
        $session = DB::table('parking_sessions')->first();
        $this->actingAs($u)->post('/sesi/'.$session->id.'/keluar-manual', ['reason' => 'Kendaraan sudah keluar melalui petugas.'])->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post('/sesi/'.$session->id.'/keluar-manual', ['reason' => 'Kendaraan sudah keluar melalui petugas.'])->assertRedirect();
        $this->assertDatabaseCount('parking_audits', 1);
        $this->assertNotNull(DB::table('parking_sessions')->first()->exited_at);
    }

    public function test_notice_remains_when_exit_before_scheduler_run(): void
    {
        $this->student();
        $this->enter();
        $this->travelTo(Carbon::parse('2026-10-26 22:01:00'));
        $id = app(Parking::class)->authorize('86:C9:10:4E', 'exit')['transaction_id'];
        app(Parking::class)->finish($id, 'passed');
        $this->assertDatabaseCount('parking_notices', 1);
    }

    public function test_capacity_cannot_drop_below_reservations_and_active_students_cannot_change(): void
    {
        $u = $this->student();
        $this->enter();
        $other = $this->student(['nim' => '1302', 'uid' => '11:22:33:44', 'plate' => 'D 99 BB']);
        app(Parking::class)->authorize($other->uid, 'entry');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post('/pengaturan', ['capacity' => 1])->assertSessionHasErrors('capacity');
        $this->put('/mahasiswa/'.$u->id, ['name' => 'Baru', 'nim' => $u->nim, 'uid' => $u->uid, 'plate' => $u->plate, 'email' => $u->email, 'vehicle' => 'Baru', 'enabled' => 1])->assertUnprocessable();
    }
}
