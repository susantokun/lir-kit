<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Skeleton Testbench sudah membuat tabel polos; playground mendapat tabel seperti aplikasi baru.
     */
    public function up(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        (require __DIR__.'/../../../stubs/fresh/database/migrations/0001_01_01_000000_create_users_table.php')->up();
    }
};
