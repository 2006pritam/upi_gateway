<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every account may buy the trial once, so remember when it was used. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('trial_used_at')->nullable();
        });

        // Accounts that already had the trial must not get it again.
        DB::table('users')->where('subscription_plan', 'trial')
            ->update(['trial_used_at' => DB::raw('COALESCE(subscription_started_at, CURRENT_TIMESTAMP)')]);

        DB::table('plan_payments')->where('plan', 'trial')->whereNotNull('applied_at')
            ->orderBy('id')->get(['user_id', 'applied_at'])
            ->each(fn ($payment) => DB::table('users')->where('id', $payment->user_id)->whereNull('trial_used_at')
                ->update(['trial_used_at' => $payment->applied_at]));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('trial_used_at');
        });
    }
};
