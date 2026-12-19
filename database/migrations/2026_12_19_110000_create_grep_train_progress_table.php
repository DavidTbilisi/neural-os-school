<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * grep_train progress kept on the account (the game's export-file JSON),
     * and the hashed token the game uses to reach it from another origin.
     */
    public function up(): void
    {
        Schema::create('grep_train_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamp('exported_at');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('sync_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sync_token_hash');
        });
        Schema::dropIfExists('grep_train_progress');
    }
};
