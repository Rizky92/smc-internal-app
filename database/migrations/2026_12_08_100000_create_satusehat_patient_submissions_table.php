<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_smc')->create('satusehat_patient_submissions', function (Blueprint $table): void {
            $table->id();

            $table->string('no_rkm_medis', 15)->index();
            $table->string('nama', 100);
            $table->char('nik', 16)->index();
            $table->string('ihs_number', 50)->nullable()->index();

            $table->enum('status', ['success', 'failed', 'duplicate', 'rejected'])->index();
            $table->enum('environment', ['development', 'production']);

            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();

            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();

            $table->string('submitted_by')->nullable();

            $table->timestamps($precision = 6);

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_smc')->dropIfExists('satusehat_patient_submissions');
    }
};
