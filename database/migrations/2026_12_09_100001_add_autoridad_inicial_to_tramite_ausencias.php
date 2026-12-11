<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_ausencias', function (Blueprint $table): void {
            $table->foreignId('autoridad_inicial_responsabilidad_id')->nullable()->constrained('unidad_responsables')->restrictOnDelete();
            $table->foreignId('autoridad_inicial_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('autoridad_inicial_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tramite_ausencias', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('autoridad_inicial_responsabilidad_id');
            $table->dropConstrainedForeignId('autoridad_inicial_user_id');
            $table->dropColumn('autoridad_inicial_at');
        });
    }
};
