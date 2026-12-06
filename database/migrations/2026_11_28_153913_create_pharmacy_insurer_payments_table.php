<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_insurer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurer_id')->constrained('pharmacy_insurers')->cascadeOnDelete();
            $table->date('paid_at');
            $table->decimal('amount', 15, 2);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['insurer_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_insurer_payments');
    }
};
