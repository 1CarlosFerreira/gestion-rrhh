<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contrato_firmas_registradas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contrato_id')->unique()->constrained('contratos_respaldo')->restrictOnDelete();
            $table->foreignId('documento_generado_id')->unique()->constrained('documentos_generados')->restrictOnDelete();
            $table->foreignId('adjunto_id')->unique()->constrained('tramite_adjuntos')->restrictOnDelete();
            $table->string('autoridad_declarada', 255);
            $table->date('fecha_firma_declarada');
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('registrado_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contrato_firmas_registradas');
    }
};
