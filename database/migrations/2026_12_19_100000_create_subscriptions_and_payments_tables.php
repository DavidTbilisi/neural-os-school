<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The paid plan (25 GEL/month through TBC Checkout). One subscription per
     * user; every charge is a payments row keyed by TBC's payId, which is what
     * makes a repeated callback harmless.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan')->default('practice');
            $table->string('status'); // active | past_due | cancelled
            $table->timestamp('current_period_end')->nullable();
            $table->string('tbc_rec_id')->nullable(); // saved card for monthly charges
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tbc_pay_id')->unique();
            $table->decimal('amount', 8, 2);
            $table->string('status'); // TBC status: Created, Succeeded, Failed, Expired, ...
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
    }
};
