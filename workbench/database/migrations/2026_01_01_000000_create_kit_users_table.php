<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Testbench skeleton already made plain tables; the playground gets the ones a new application gets.
     */
    public function up(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        (require __DIR__.'/../../../stubs/fresh/database/migrations/0001_01_01_000000_create_users_table.php')->up();
    }
};
