<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The profile of a person: photo, birth date, gender, job title, short biography, and why and until when an account
 * is switched off. Columns that are already there are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();

        $columns = [
            'status' => fn (Blueprint $blueprint) => $blueprint->string('status', 20)->default('active'),
            'suspended_until' => fn (Blueprint $blueprint) => $blueprint->timestamp('suspended_until')->nullable(),
            'status_reason' => fn (Blueprint $blueprint) => $blueprint->string('status_reason')->nullable(),
            'avatar' => fn (Blueprint $blueprint) => $blueprint->string('avatar')->nullable(),
            'birthday' => fn (Blueprint $blueprint) => $blueprint->date('birthday')->nullable(),
            'gender' => fn (Blueprint $blueprint) => $blueprint->string('gender', 10)->nullable(),
            'position_id' => fn (Blueprint $blueprint) => $blueprint->unsignedBigInteger('position_id')->nullable()->index(),
            'biodata' => fn (Blueprint $blueprint) => $blueprint->text('biodata')->nullable(),
        ];

        // An application that already keeps the photo in `avatar_path` goes on using it.
        if (Schema::hasColumn($table, 'avatar_path')) {
            unset($columns['avatar']);
        }

        $previous = Schema::hasColumn($table, 'email') ? 'email' : 'id';

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($add, $previous) {
                    $add($blueprint)->after($previous);
                });
            }

            $previous = $column;
        }
    }

    public function down(): void
    {
        // Left in place on purpose: some of these columns may have existed before, and they hold people's data.
    }
};
