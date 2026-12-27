<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropForeign(['candidate_profile_id']);
            $table->unsignedBigInteger('candidate_profile_id')->nullable()->change();
            $table->foreign('candidate_profile_id')
                ->references('id')->on('candidate_profiles')->nullOnDelete();
        });

        Schema::table('privacy_consents', function (Blueprint $table) {
            $table->dropForeign(['candidate_profile_id']);
            $table->unsignedBigInteger('candidate_profile_id')->nullable()->change();
            $table->foreign('candidate_profile_id')
                ->references('id')->on('candidate_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Deliberately keep both columns nullable: account deletion may already
        // have detached historical applications and consent evidence. Requiring
        // a profile again would make a safe rollback impossible without inventing
        // candidate identities.
    }
};
