<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('privacy_consents', function (Blueprint $table) {
            $table->text('policy_text')->nullable();
            $table->char('policy_hash', 64)->nullable();
            $table->char('capture_ip_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('privacy_consents', function (Blueprint $table) {
            $table->dropColumn(['policy_text', 'policy_hash', 'capture_ip_hash']);
        });
    }
};
