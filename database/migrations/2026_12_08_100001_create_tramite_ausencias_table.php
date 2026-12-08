<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_ausencias', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tramite_id')->unique()->constrained('tramites')->restrictOnDelete();
            $table->foreignId('unidad_dotacion_id')->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->foreignId('funcionario_id')->constrained('personas')->restrictOnDelete();
            $table->foreignId('motivo_ausencia_id')->nullable()->constrained('motivos_ausencia')->restrictOnDelete();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->text('justificacion')->nullable();
            $table->string('modalidad_entrada', 40);
            $table->string('referencia_autorizacion_previa', 255)->nullable();
            $table->foreignId('candidato_persona_id')->nullable()->constrained('personas')->restrictOnDelete();
            $table->string('candidato_nuevo_rut', 12)->nullable();
            $table->string('candidato_nuevo_nombre', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['funcionario_id', 'fecha_desde', 'fecha_hasta'], 'ausencia_funcionario_periodo_idx');
            $table->index(['unidad_dotacion_id', 'fecha_desde'], 'ausencia_dotacion_fecha_idx');
            $table->index(['modalidad_entrada', 'fecha_desde'], 'ausencia_modalidad_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_ausencias');
    }
};
