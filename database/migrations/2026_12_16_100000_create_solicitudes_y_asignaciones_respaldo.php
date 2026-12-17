<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_respaldo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tramite_id')->unique()->constrained('tramites')->restrictOnDelete();
            $table->foreignId('unidad_solicitante_id')->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->foreignId('unidad_receptora_id')->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->foreignId('tramite_ausencia_id')->nullable()->constrained('tramite_ausencias')->restrictOnDelete();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->unsignedSmallInteger('cantidad');
            $table->text('justificacion');
            $table->timestamps();
            $table->index(['unidad_solicitante_id', 'created_at']);
            $table->index(['unidad_receptora_id', 'fecha_desde', 'fecha_hasta'], 'solicitudes_receptora_periodo_idx');
        });

        Schema::create('respaldo_asignaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('respaldo_id')->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('version_id');
            $table->foreign(['respaldo_id', 'version_id'], 'asignacion_version_fk')->references(['respaldo_id', 'id'])->on('respaldo_administrativo_versiones')->restrictOnDelete();
            $table->foreignId('solicitud_respaldo_id')->nullable()->constrained('solicitudes_respaldo')->restrictOnDelete();
            $table->foreignId('unidad_receptora_id')->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->foreignId('asignado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('asignado_at')->useCurrent();
            $table->text('fundamento');
            $table->foreignId('liberado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('liberado_at')->nullable();
            $table->text('motivo_liberacion')->nullable();
            $table->index(['solicitud_respaldo_id', 'liberado_at']);
            $table->index(['unidad_receptora_id', 'liberado_at']);
            $table->index(['respaldo_id', 'asignado_at']);
        });

        // MySQL no tiene índices parciales. La clave primaria de esta tabla
        // garantiza una sola asignación activa por respaldo en ambos motores.
        Schema::create('respaldo_asignaciones_activas', function (Blueprint $table): void {
            $table->foreignId('respaldo_id')->primary()->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('asignacion_id')->unique()->constrained('respaldo_asignaciones')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE solicitudes_respaldo ADD CONSTRAINT solicitud_respaldo_periodo_check CHECK (fecha_desde <= fecha_hasta AND cantidad > 0)');
            DB::statement('ALTER TABLE respaldo_asignaciones ADD CONSTRAINT asignacion_respaldo_periodo_check CHECK (fecha_desde <= fecha_hasta)');
            DB::statement('ALTER TABLE respaldo_asignaciones ADD CONSTRAINT asignacion_liberacion_check CHECK ((liberado_at IS NULL AND liberado_por IS NULL AND motivo_liberacion IS NULL) OR (liberado_at IS NOT NULL AND liberado_por IS NOT NULL AND motivo_liberacion IS NOT NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldo_asignaciones_activas');
        Schema::dropIfExists('respaldo_asignaciones');
        Schema::dropIfExists('solicitudes_respaldo');
    }
};
