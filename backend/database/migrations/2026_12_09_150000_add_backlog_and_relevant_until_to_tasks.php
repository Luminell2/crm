<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dateTime('due_at')->nullable()->change();
            $table->date('relevant_until')->nullable()->after('due_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['relevant_until']);
            $table->dropColumn('relevant_until');
            $table->dateTime('due_at')->nullable(false)->change();
        });
    }
};
