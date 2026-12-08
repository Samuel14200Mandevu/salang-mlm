<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_trash_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('item_type', 32); // deposit|withdrawal
            $table->string('action', 32); // cancelled|hidden
            $table->nullableMorphs('source'); // Transaction / Withdrawal
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('currency', 8)->default('USD');
            $table->string('reference')->nullable();
            $table->string('method')->nullable();
            $table->string('provider')->nullable();
            $table->string('status_before', 32)->nullable();
            $table->string('status_after', 32)->nullable();
            $table->string('title')->nullable();
            $table->text('summary')->nullable();
            $table->json('snapshot')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('trashed_at')->useCurrent();
            $table->foreignId('purged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->index(['item_type', 'trashed_at']);
            $table->index(['action', 'trashed_at']);
            $table->index(['purged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_trash_items');
    }
};
