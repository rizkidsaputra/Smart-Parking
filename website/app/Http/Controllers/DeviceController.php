<?php

namespace App\Http\Controllers;

use App\Services\Parking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeviceController extends Controller
{
    public function index()
    {
        return view('device', ['transactions' => DB::table('gate_transactions')->join('users', 'users.id', '=', 'gate_transactions.user_id')->select('gate_transactions.*', 'users.name', 'users.plate')->orderByDesc('gate_transactions.created_at')->paginate(15), 'audits' => DB::table('parking_audits')->join('users', 'users.id', '=', 'parking_audits.admin_id')->select('parking_audits.*', 'users.name')->orderByDesc('parking_audits.id')->limit(15)->get()]);
    }

    public function resolve(Request $r, string $id, Parking $p)
    {
        $v = $r->validate(['outcome' => 'required|in:passed,cancelled', 'reason' => 'required|string|min:10|max:1000']);
        DB::transaction(function () use ($r, $v, $id, $p) {
            DB::table('parking_settings')->where('id', 1)->lockForUpdate()->first();
            $tx = DB::table('gate_transactions')->where('id', $id)->first();
            abort_unless($tx, 404);
            if (! in_array($tx->state, ['pending', 'expired'])) {
                throw ValidationException::withMessages(['transaction' => 'Transaksi sudah diselesaikan.']);
            }
            if ($v['outcome'] === 'passed') {
                $active = DB::table('parking_sessions')->where('user_id', $tx->user_id)->whereNull('exited_at')->exists();
                if (($tx->direction === 'entry' && $active) || ($tx->direction === 'exit' && ! $active)) {
                    throw ValidationException::withMessages(['transaction' => 'Status sesi tidak sesuai. Periksa riwayat sebelum koreksi.']);
                }
                if (DB::table('gate_transactions')->where('user_id', $tx->user_id)->where('created_at', '>', $tx->created_at)->where('state', 'confirmed')->exists()) {
                    throw ValidationException::withMessages(['transaction' => 'Ada transaksi baru yang sudah dikonfirmasi. Koreksi lama tidak dapat diterapkan.']);
                }
                if ($tx->direction === 'entry' && DB::table('parking_sessions')->whereNull('exited_at')->count() >= DB::table('parking_settings')->value('capacity')) {
                    throw ValidationException::withMessages(['transaction' => 'Kapasitas penuh. Periksa catatan kendaraan terlebih dahulu.']);
                }
            }
            DB::table('gate_transactions')->where('id', $id)->update(['state' => 'pending', 'expires_at' => now()->addMinute()]);
            $p->finish($id, $v['outcome']);
            DB::table('parking_audits')->insert(['admin_id' => $r->user()->id, 'action' => 'resolve_'.$v['outcome'], 'reference' => $id, 'reason' => $v['reason'], 'created_at' => now()]);
        });

        return back()->with('success', 'Transaksi dikoreksi. Waktu koreksi digunakan sebagai waktu transaksi; alasan tersimpan pada audit.');
    }

    public function manualExit(Request $r, int $id)
    {
        $v = $r->validate(['reason' => 'required|string|min:10|max:1000']);
        DB::transaction(function () use ($r, $v, $id) {
            DB::table('parking_settings')->where('id', 1)->lockForUpdate()->first();
            $s = DB::table('parking_sessions')->where('id', $id)->whereNull('exited_at')->first();
            abort_unless($s, 404);
            if (DB::table('gate_transactions')->where('user_id', $s->user_id)->where('state', 'pending')->where('expires_at', '>', now())->exists()) {
                throw ValidationException::withMessages(['transaction' => 'Selesaikan transaksi gerbang terlebih dahulu.']);
            }
            DB::table('parking_sessions')->where('id', $id)->update(['exited_at' => now(), 'exit_transaction' => (string) Str::uuid()]);
            DB::table('parking_audits')->insert(['admin_id' => $r->user()->id, 'action' => 'manual_exit', 'reference' => (string) $id, 'reason' => $v['reason'], 'created_at' => now()]);
        });

        return back()->with('success','Kendaraan dicatat keluar berdasarkan pemeriksaan petugas.');
    }
}
