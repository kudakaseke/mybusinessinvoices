<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('super_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_email');
            $table->foreignId('business_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action')->index();
            $table->string('reason', 500);
            $table->json('changes');
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('platform_failures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20);
            $table->string('subject', 30);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('error_type');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_failures');
        Schema::dropIfExists('admin_audit_logs');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('suspended_at');
        });
    }
};
