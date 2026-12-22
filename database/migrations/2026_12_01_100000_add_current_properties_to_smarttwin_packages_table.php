<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SmartTwin's description of the dwelling as it is: the parts with their Rc values and
        // surfaces, the windows per glass type, the systems. "Gegevens woning bekijken" shows it as
        // the detail under each part (decision 2026-11-10-smarttwin-huidige-toestand-indeling, H1).
        Schema::table('smarttwin_packages', function (Blueprint $table) {
            $table->json('current_properties')->nullable()->after('current_result');
        });
    }

    public function down(): void
    {
        Schema::table('smarttwin_packages', function (Blueprint $table) {
            $table->dropColumn('current_properties');
        });
    }
};
