<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('respaldo_asignaciones_activas', function (Blueprint $table): void {
            $table->unique(['respaldo_id', 'asignacion_id'], 'asignacion_activa_par_unico');
        });

        Schema::create('contratos_respaldo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tramite_id')->unique()->constrained('tramites')->restrictOnDelete();
            $table->foreignId('asignacion_id')->constrained('respaldo_asignaciones')->restrictOnDelete();
            $table->foreignId('respaldo_id')->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('unidad_receptora_id')->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->foreignId('candidato_persona_id')->nullable()->constrained('personas')->restrictOnDelete();
            $table->string('candidato_propuesto_rut', 12)->nullable();
            $table->string('candidato_propuesto_nombre')->nullable();
            $table->date('fecha_desde')->nullable();
            $table->date('fecha_hasta')->nullable();
            $table->string('cargo')->nullable();
            $table->foreignId('estamento_id')->nullable()->constrained('estamentos')->restrictOnDelete();
            $table->foreignId('profesion_id')->nullable()->constrained('profesiones')->restrictOnDelete();
            $table->foreignId('calidad_contractual_id')->nullable()->constrained('calidades_contractuales')->restrictOnDelete();
            $table->unsignedSmallInteger('grado_eus')->nullable();
            $table->unsignedSmallInteger('jornada_horas')->nullable();
            $table->timestamps();
            $table->index(['unidad_receptora_id', 'created_at']);
            $table->index(['candidato_persona_id', 'fecha_desde', 'fecha_hasta'], 'contrato_candidato_periodo_idx');
        });

        Schema::create('reservas_contrato_respaldo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contrato_id')->constrained('contratos_respaldo')->restrictOnDelete();
            $table->foreignId('asignacion_id')->constrained('respaldo_asignaciones')->restrictOnDelete();
            $table->foreignId('respaldo_id')->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('reservado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('reservado_at');
            $table->foreignId('liberado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('liberado_at')->nullable();
            $table->text('motivo_liberacion')->nullable();
            $table->index(['contrato_id', 'liberado_at']);
        });
        Schema::create('reservas_contrato_respaldo_activas', function (Blueprint $table): void {
            $table->foreignId('respaldo_id')->primary()->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('asignacion_id')->unique()->constrained('respaldo_asignaciones')->restrictOnDelete();
            $table->foreignId('reserva_id')->unique()->constrained('reservas_contrato_respaldo')->restrictOnDelete();
            $table->foreign(['respaldo_id', 'asignacion_id'], 'reserva_asignacion_activa_fk')
                ->references(['respaldo_id', 'asignacion_id'])->on('respaldo_asignaciones_activas')->restrictOnDelete();
        });

        Schema::create('reservas_contrato_persona', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contrato_id')->constrained('contratos_respaldo')->restrictOnDelete();
            $table->foreignId('persona_id')->constrained('personas')->restrictOnDelete();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->foreignId('reservado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('reservado_at');
            $table->foreignId('liberado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('liberado_at')->nullable();
            $table->text('motivo_liberacion')->nullable();
            $table->index(['persona_id', 'liberado_at', 'fecha_desde', 'fecha_hasta'], 'reserva_contrato_persona_periodo_idx');
            $table->index(['contrato_id', 'liberado_at']);
        });
        Schema::create('reservas_contrato_persona_activas', function (Blueprint $table): void {
            $table->foreignId('contrato_id')->primary()->constrained('contratos_respaldo')->restrictOnDelete();
            $table->foreignId('reserva_id')->unique()->constrained('reservas_contrato_persona')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE contratos_respaldo ADD CONSTRAINT contrato_periodo_check CHECK ((fecha_desde IS NULL AND fecha_hasta IS NULL) OR (fecha_desde IS NOT NULL AND fecha_hasta IS NOT NULL AND fecha_desde <= fecha_hasta))');
            DB::statement('ALTER TABLE reservas_contrato_persona ADD CONSTRAINT reserva_contrato_periodo_check CHECK (fecha_desde <= fecha_hasta)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas_contrato_persona_activas');
        Schema::dropIfExists('reservas_contrato_persona');
        Schema::dropIfExists('reservas_contrato_respaldo_activas');
        Schema::dropIfExists('reservas_contrato_respaldo');
        Schema::dropIfExists('contratos_respaldo');
        Schema::table('respaldo_asignaciones_activas', function (Blueprint $table): void {
            $table->dropUnique('asignacion_activa_par_unico');
        });
    }
};
