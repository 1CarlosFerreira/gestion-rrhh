<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\TramiteAdjunto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PreparaContratoFormalizable;
use Tests\TestCase;

class FormalizacionContratoMysqlTest extends TestCase
{
    use PreparaContratoFormalizable;

    public function test_dos_sesiones_concurrentes_consumen_el_respaldo_una_sola_vez(): void
    {
        $database = getenv('RRHH_MYSQL_F6_TEST_DATABASE');
        if (! is_string($database) || ! str_starts_with($database, 'gestion_rrhh_f6_test_')) {
            $this->markTestSkipped('Requiere esquema MySQL QA vacío de fase 6.');
        }
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertStringStartsWith('8.4.', DB::selectOne('select version() as v')->v);
        $this->assertSame(0, (int) DB::selectOne('select count(*) as n from information_schema.tables where table_schema = ?', [$database])->n);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->prepararContratoFormalizable();

        $procesos = [];
        DB::beginTransaction();
        try {
            Persona::query()->whereKey($this->contrato->candidato_persona_id)->lockForUpdate()->firstOrFail();
            foreach (['A', 'B'] as $id) {
                $proceso = proc_open(['php', base_path('tests/Support/formalizacion_f6_mysql_worker.php'),
                    (string) $this->contrato->id, (string) $this->gp->id, (string) $this->documento->id, Storage::disk('private')->path('')],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($proceso);
                $procesos[$id] = [$proceso, $pipes];
            }
            foreach ($procesos as [$proceso, $pipes]) {
                stream_set_timeout($pipes[1], 15);
                $this->assertSame("listo\n", fgets($pipes[1]));
            }
            usleep(300000);
        } finally {
            DB::commit();
        }
        $salidas = [];
        foreach ($procesos as [$proceso, $pipes]) {
            $salidas[] = trim(stream_get_contents($pipes[1]));
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($proceso), $error);
        }

        $this->assertEqualsCanonicalizing(['formalizada', 'rechazada'], $salidas);
        $this->assertDatabaseCount('contrato_formalizaciones', 1);
        $this->assertDatabaseCount('contrato_firmas_registradas', 1);
        $this->assertDatabaseCount('reservas_contrato_respaldo_activas', 0);
        $this->assertDatabaseCount('reservas_contrato_persona_activas', 1);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->assertSame(1, $this->contrato->tramite->historial()->where('action_code', 'FORMALIZAR')->count());
        $this->assertSame(1, $this->contrato->respaldo->tramite->historial()->where('action_code', 'CONSUMIR_RESPALDO')->count());
        $this->assertEqualsCanonicalizing(TramiteAdjunto::query()->pluck('storage_path')->all(), Storage::disk('private')->allFiles());
        $this->assertSame(0, DB::transactionLevel());
    }
}
