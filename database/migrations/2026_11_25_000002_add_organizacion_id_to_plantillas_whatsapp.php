<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plantillas_whatsapp') && !Schema::hasColumn('plantillas_whatsapp', 'organizacion_id')) {
            Schema::table('plantillas_whatsapp', function (Blueprint $table) {
                $table->unsignedBigInteger('organizacion_id')->nullable()->after('id');
                $table->foreign('organizacion_id')->references('id')->on('organizaciones')->onDelete('cascade');
                $table->index('organizacion_id', 'plantillas_wa_org_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('plantillas_whatsapp') && Schema::hasColumn('plantillas_whatsapp', 'organizacion_id')) {
            Schema::table('plantillas_whatsapp', function (Blueprint $table) {
                $table->dropForeign(['organizacion_id']);
                $table->dropIndex('plantillas_wa_org_idx');
                $table->dropColumn('organizacion_id');
            });
        }
    }
};
