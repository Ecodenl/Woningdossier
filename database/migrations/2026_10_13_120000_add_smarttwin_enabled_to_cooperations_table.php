<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperations', function (Blueprint $table) {
            // Whether this cooperation takes part in SmartTwin. Off by default, so every existing
            // cooperation keeps working as it did without SmartTwin, and a super admin switches it on
            // per cooperation once that cooperation has agreed to it. SMARTTWIN_ENABLED stays the
            // switch above this one: with it off, no cooperation reaches SmartTwin.
            $table->boolean('smarttwin_enabled')->default(false)->after('econobis_api_key');
        });
    }

    public function down(): void
    {
        Schema::table('cooperations', function (Blueprint $table) {
            $table->dropColumn('smarttwin_enabled');
        });
    }
};
