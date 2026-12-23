<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations_registrations', function (Blueprint $table): void {
            // The questions as the person read them when answering: field name to label and type
            $table->json('form_questions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_registrations_registrations', function (Blueprint $table): void {
            $table->dropColumn('form_questions');
        });
    }
};
