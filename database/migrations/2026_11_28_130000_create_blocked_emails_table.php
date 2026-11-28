<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Emails that may never sign in or (re-)register, by password or social login.
        Schema::create('blocked_emails', function (Blueprint $table) {
            $table->id();
            $table->string('email')->comment('As entered, for display');
            // Normalised form used for matching (lowercase; Gmail dots/+tags removed).
            $table->string('email_normalized')->unique();
            $table->string('reason')->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Deleting a user must not erase revenue history: keep the payment,
        // detach it from the account, and snapshot who the buyer was.
        Schema::table('payments', function (Blueprint $table) {
            $table->string('customer_name')->nullable()->after('user_id');
            $table->string('customer_email')->nullable()->after('customer_name');
            // Who recorded a manual (non-Midtrans) payment.
            $table->foreignId('recorded_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
        });

        DB::statement('UPDATE payments p JOIN users u ON u.id = p.user_id SET p.customer_name = u.name, p.customer_email = u.email');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn(['customer_name', 'customer_email']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::dropIfExists('blocked_emails');
    }
};
