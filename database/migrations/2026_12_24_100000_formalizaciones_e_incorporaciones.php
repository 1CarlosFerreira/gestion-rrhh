<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persona_unidad_vinculos', function (Blueprint $table): void {
            $table->unsignedSmallInteger('jornada_horas')->nullable();
            $table->string('cargo_funcion', 255)->change();
            $table->string('cargo_funcion_normalizado', 255)->change();
        });

        Schema::create('contrato_formalizaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contrato_id')->unique()->constrained('contratos_respaldo')->restrictOnDelete();
            $table->foreignId('firma_id')->unique()->constrained('contrato_firmas_registradas')->restrictOnDelete();
            $table->foreignId('respaldo_id')->unique()->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('reserva_respaldo_id')->unique()->constrained('reservas_contrato_respaldo')->restrictOnDelete();
            $table->string('referencia');
            $table->foreignId('formalizado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('formalizado_at');
        });

        Schema::create('contrato_incorporaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('formalizacion_id')->unique()->constrained('contrato_formalizaciones')->restrictOnDelete();
            $table->foreignId('vinculo_id')->nullable()->unique()->constrained('persona_unidad_vinculos')->restrictOnDelete();
            $table->date('fecha_efectiva')->nullable();
            $table->date('fecha_no_presentacion')->nullable();
            $table->text('motivo')->nullable();
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('registrado_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contrato_incorporaciones');
        Schema::dropIfExists('contrato_formalizaciones');
        Schema::table('persona_unidad_vinculos', function (Blueprint $table): void {
            $table->dropColumn('jornada_horas');
            $table->string('cargo_funcion', 200)->change();
            $table->string('cargo_funcion_normalizado', 200)->change();
        });
    }
};
