<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Data demo hanya untuk lokal.');
        }
        foreach ([['name' => 'Administrator TULT', 'email' => 'admin@myparkir.test', 'role' => 'admin'], ['name' => 'Mahasiswa Demo', 'email' => 'mahasiswa@myparkir.test', 'role' => 'student', 'nim' => '1301220001', 'uid' => '86:C9:10:4E', 'plate' => 'D 1234 TULT', 'vehicle' => 'Honda Vario']] as $data) {
            if (! User::where('email', $data['email'])->exists()) {
                $u = new User;
                $u->forceFill([...$data, 'password' => Hash::make('ParkirTULT!2026')])->save();
            }
        }
    }
}
