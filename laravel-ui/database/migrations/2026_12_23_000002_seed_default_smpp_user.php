<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration {
    public function up(): void
    {
        $exists = DB::table('users')->where('email', 'smpp@iotivity.in')->exists();
        if (!$exists) {
            DB::table('users')->insert([
                'name' => 'SMPP Admin',
                'email' => 'smpp@iotivity.in',
                'password' => Hash::make('Admin@123'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('email', 'smpp@iotivity.in')->delete();
    }
};
