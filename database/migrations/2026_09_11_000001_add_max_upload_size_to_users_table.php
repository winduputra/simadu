<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Per-user override for maximum upload size per file, in megabytes.
            // NULL means "use the global default from system settings".
            $table->unsignedInteger('max_upload_size')->nullable()->after('storage_used');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('max_upload_size');
        });
    }
};
