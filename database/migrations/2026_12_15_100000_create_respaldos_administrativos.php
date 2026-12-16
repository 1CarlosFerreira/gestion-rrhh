<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('respaldos_administrativos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tramite_id')->unique()->constrained('tramites')->restrictOnDelete();
            $table->string('origen', 20);
            $table->foreignId('tramite_ausencia_id')->nullable()->unique()->constrained('tramite_ausencias')->restrictOnDelete();
            $table->unsignedBigInteger('version_vigente_id')->nullable();
            $table->timestamps();
            $table->index(['origen', 'created_at']);
        });

        Schema::create('respaldo_administrativo_versiones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('respaldo_id')->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->foreignId('funcionario_origen_id')->constrained('personas')->restrictOnDelete();
            $table->foreignId('unidad_origen_id')->nullable()->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->string('referencia_acto', 255)->nullable();
            $table->string('emisor_acto', 255)->nullable();
            $table->date('fecha_acto')->nullable();
            $table->text('fundamento')->nullable();
            $table->text('motivo_correccion')->nullable();
            $table->foreignId('evidencia_adjunto_id')->nullable()->constrained('tramite_adjuntos')->restrictOnDelete();
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['respaldo_id', 'numero']);
            $table->unique(['respaldo_id', 'id']);
            $table->index(['funcionario_origen_id', 'fecha_desde', 'fecha_hasta'], 'respaldo_admin_persona_periodo_idx');
        });

        Schema::table('respaldos_administrativos', function (Blueprint $table): void {
            $table->foreign(['id', 'version_vigente_id'])->references(['respaldo_id', 'id'])->on('respaldo_administrativo_versiones')->restrictOnDelete();
        });

        Schema::create('respaldo_correcciones_pendientes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('respaldo_id')->unique()->constrained('respaldos_administrativos')->restrictOnDelete();
            $table->foreignId('version_propuesta_id');
            $table->foreignId('version_base_id');
            $table->foreign(['respaldo_id', 'version_propuesta_id'], 'correccion_version_propuesta_fk')->references(['respaldo_id', 'id'])->on('respaldo_administrativo_versiones')->restrictOnDelete();
            $table->foreign(['respaldo_id', 'version_base_id'], 'correccion_version_base_fk')->references(['respaldo_id', 'id'])->on('respaldo_administrativo_versiones')->restrictOnDelete();
            $table->foreignId('propuesto_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE respaldos_administrativos ADD CONSTRAINT respaldo_origen_check CHECK ((origen = 'AUSENCIA' AND tramite_ausencia_id IS NOT NULL) OR (origen = 'EXTERNO' AND tramite_ausencia_id IS NULL))");
            DB::statement('ALTER TABLE respaldo_administrativo_versiones ADD CONSTRAINT respaldo_periodo_check CHECK (fecha_desde <= fecha_hasta)');
            DB::statement('ALTER TABLE respaldo_correcciones_pendientes ADD CONSTRAINT respaldo_correccion_versiones_check CHECK (version_base_id <> version_propuesta_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldo_correcciones_pendientes');
        Schema::table('respaldos_administrativos', fn (Blueprint $table) => $table->dropForeign(['id', 'version_vigente_id']));
        Schema::dropIfExists('respaldo_administrativo_versiones');
        Schema::dropIfExists('respaldos_administrativos');
    }
};
