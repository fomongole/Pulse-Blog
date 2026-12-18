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
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // thread root; deleting the root deletes the whole thread
            $table->foreignId('parent_id')->nullable()
                ->constrained('comments')->cascadeOnDelete();

            // the exact comment answered; if it disappears, the answer stays with NULL here
            $table->foreignId('reply_to_comment_id')->nullable()
                ->constrained('comments')->nullOnDelete();

            $table->text('body');
            $table->timestamps();

            $table->index(['post_id', 'parent_id', 'created_at']);   // top-level comments of a post
            $table->index(['parent_id', 'created_at']);               // replies of a thread
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
