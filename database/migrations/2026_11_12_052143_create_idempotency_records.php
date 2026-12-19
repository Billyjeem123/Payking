<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('idempotency_records', function (Blueprint $table) {
            $table->id();

            $table->char('scope_hash', 64);
            $table->char('key_hash', 64);
            $table->char('request_hash', 64);

            $table->string('status', 20)->default('processing');

            $table->longText('response_body')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_headers')->nullable();

            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(
                ['scope_hash', 'key_hash'],
                'idempotency_scope_key_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_records');
    }
};
