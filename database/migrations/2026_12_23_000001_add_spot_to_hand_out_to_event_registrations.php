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
            // The confirmed spot it freed when its account went is still to be given to somebody
            $table->boolean('spot_to_hand_out')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('event_registrations_registrations', function (Blueprint $table): void {
            $table->dropColumn('spot_to_hand_out');
        });
    }
};
