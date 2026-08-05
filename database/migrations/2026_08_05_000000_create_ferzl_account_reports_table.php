<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFerzlAccountReportsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tbl_ferzl_account_report', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique();
            $table->boolean('is_received');
            $table->date('received_at')->nullable();
            $table->string('responsible_phone', 64);
            $table->text('note')->nullable();
            $table->foreignId('reported_by_user_id');
            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('tbl_organization')
                ->onUpdate('cascade')
                ->onDelete('cascade');

            $table->foreign('reported_by_user_id')
                ->references('id')
                ->on('users')
                ->onUpdate('cascade')
                ->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tbl_ferzl_account_report');
    }
}
