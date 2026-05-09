<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('plans')->where('code', 'basic')->update(['max_api_keys' => 2]);
    }

    public function down(): void
    {
        DB::table('plans')->where('code', 'basic')->update(['max_api_keys' => 1]);
    }
};
