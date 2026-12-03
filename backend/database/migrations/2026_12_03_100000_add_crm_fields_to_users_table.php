<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('employee')->after('password')->index();
            $table->string('position')->nullable()->after('role');
            $table->foreignId('manager_id')->nullable()->after('position')->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('manager_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
            $table->dropColumn(['role', 'position', 'is_active']);
        });
    }
};
