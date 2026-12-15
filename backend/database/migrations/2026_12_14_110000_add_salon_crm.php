<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salons', function (Blueprint $t) {
            $t->json('features')->nullable();
            $t->date('close_from')->default(today('Europe/Warsaw')->toDateString());
        });
        Schema::table('clients', fn (Blueprint $t) => $t->decimal('discount', 5, 2)->default(0));
        Schema::create('client_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind');
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('wait_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('service_id')->constrained()->cascadeOnDelete();
            $t->foreignId('worker_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('from_date');
            $t->date('to_date');
            $t->string('earliest', 5);
            $t->string('latest', 5);
            $t->json('days');
            $t->unsignedSmallInteger('priority');
            $t->text('notes')->nullable();
            $t->string('state')->default('waiting');
            $t->timestamps();
            $t->index(['salon_id', 'state', 'to_date']);
        });
        DB::statement("CREATE UNIQUE INDEX one_active_wait ON wait_entries (client_id) WHERE state IN ('waiting','offered')");
    }

    public function down(): void
    {
        Schema::dropIfExists('wait_entries');
        Schema::dropIfExists('client_entries');
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn('discount'));
        Schema::table('salons', fn (Blueprint $t) => $t->dropColumn(['features', 'close_from']));
    }
};
