<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Existing admins retain their current authority; role=user remains unchanged.
            $table->string('admin_role', 20)->default('super');
        });
        Schema::create('admin_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->json('details')->nullable();
            $table->timestamps();
        });
        Schema::create('ml_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20);
            $table->date('reference_date')->nullable();
            $table->boolean('historical_replay')->default(false);
            $table->text('summary')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_runs');
        Schema::dropIfExists('admin_activities');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('admin_role'));
    }
};
