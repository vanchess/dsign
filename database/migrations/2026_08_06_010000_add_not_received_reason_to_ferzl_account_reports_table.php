<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNotReceivedReasonToFerzlAccountReportsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('tbl_ferzl_account_report', function (Blueprint $table) {
            $table->text('not_received_reason')->nullable()->after('is_received');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('tbl_ferzl_account_report', function (Blueprint $table) {
            $table->dropColumn('not_received_reason');
        });
    }
}
