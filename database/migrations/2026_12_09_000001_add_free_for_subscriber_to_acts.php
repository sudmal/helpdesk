<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acts', function (Blueprint $table) {
            $table->boolean('free_for_subscriber')->default(false)->after('promotion_price');
            $table->unsignedBigInteger('free_for_subscriber_by')->nullable()->after('free_for_subscriber');
            $table->timestamp('free_for_subscriber_at')->nullable()->after('free_for_subscriber_by');

            $table->foreign('free_for_subscriber_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('acts', function (Blueprint $table) {
            $table->dropForeign(['free_for_subscriber_by']);
            $table->dropColumn(['free_for_subscriber', 'free_for_subscriber_by', 'free_for_subscriber_at']);
        });
    }
};
