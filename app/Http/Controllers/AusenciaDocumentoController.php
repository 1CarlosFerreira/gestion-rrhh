<?php

namespace App\Http\Controllers;

use App\Actions\Ausencias\GestionarDocumentacionAusencia;
use App\Models\DocumentoGenerado;
use App\Models\Tramite;
use App\Models\TramiteAdjunto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AusenciaDocumentoController extends Controller
{
    public function preview(Tramite $tramite, GestionarDocumentacionAusencia $accion): StreamedResponse
    {
        $bytes = $accion->previsualizar($tramite, auth()->user());

        return response()->stream(fn () => print ($bytes), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="ausencia-previsualizacion.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function generate(Request $request, Tramite $tramite, GestionarDocumentacionAusencia $accion): RedirectResponse
    {
        $datos = $request->validate(['observacion' => ['nullable', 'string', 'max:2000']]);
        $accion->generar($tramite, $request->user(), $datos['observacion'] ?? null);

        return back()->with('status', 'Documento de ausencia generado.');
    }

    public function track(Request $request, Tramite $tramite, GestionarDocumentacionAusencia $accion): RedirectResponse
    {
        $datos = $request->validate(['referencia' => ['required', 'string', 'max:255'], 'archivo' => ['required', 'file', 'mimes:pdf', 'max:10240']]);
        $accion->registrarSeguimiento($tramite, $request->user(), $datos['referencia'], $request->file('archivo'));

        return back()->with('status', 'Seguimiento manual DocDigital registrado.');
    }

    public function attachment(Tramite $tramite, TramiteAdjunto $adjunto): StreamedResponse
    {
        Gate::authorize('generar-documento-ausencia', $tramite);
        abort_unless($adjunto->tramite_id === $tramite->id && $adjunto->esSeguimientoAusencia()
            && $adjunto->mime_type === 'application/pdf' && Storage::disk('private')->exists($adjunto->storage_path), 404);

        return Storage::disk('private')->download($adjunto->storage_path, $adjunto->original_name, ['Cache-Control' => 'no-store, private']);
    }

    public function document(Request $request, Tramite $tramite, DocumentoGenerado $documento): StreamedResponse
    {
        Gate::authorize('ver-documento-ausencia', [$tramite, $documento]);
        $adjunto = $documento->adjunto;
        abort_unless(Storage::disk('private')->exists($adjunto->storage_path), 404);

        if ($request->boolean('descargar')) {
            return Storage::disk('private')->download($adjunto->storage_path, $adjunto->original_name, ['Cache-Control' => 'no-store, private']);
        }

        return Storage::disk('private')->response($adjunto->storage_path, $adjunto->original_name, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$adjunto->original_name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
