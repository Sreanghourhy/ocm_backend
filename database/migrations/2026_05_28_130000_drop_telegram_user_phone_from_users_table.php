<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'telegram_user_phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('telegram_user_phone');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('users', 'telegram_user_phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('telegram_user_phone', 191)
                    ->nullable()
                    ->comment('The user phone of the telegram account')
                    ->after('telegram_user_id');
            });
        }
    }
};
