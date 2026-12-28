<?php

namespace App\Http\Controllers;

use App\Actions\Respaldos\FormalizarContrato;
use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarDocumentacionContrato;
use App\Http\Requests\FormalizarContratoRequest;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\TramiteAdjunto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContratoDocumentoController extends Controller
{
    public function preview(ContratoRespaldo $contrato, GestionarDocumentacionContrato $accion): StreamedResponse
    {
        $bytes = $accion->previsualizar($contrato, auth()->user());

        return response()->stream(fn () => print ($bytes), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="memorandum-previsualizacion.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function generate(Request $request, ContratoRespaldo $contrato, GestionarDocumentacionContrato $accion): RedirectResponse
    {
        $datos = $request->validate(['observacion' => ['nullable', 'string', 'max:2000']]);
        $accion->generar($contrato, $request->user(), $datos['observacion'] ?? null);

        return back()->with('status', 'Nueva versión del memorándum generada.');
    }

    public function track(Request $request, ContratoRespaldo $contrato, GestionarDocumentacionContrato $accion): RedirectResponse
    {
        $datos = $request->validate([
            'referencia' => ['required', 'string', 'max:255'],
            'archivo' => ['required', 'file', 'max:10240', 'mimes:pdf'],
        ]);
        $accion->registrarEnvio($contrato, $request->user(), $datos['referencia'], $request->file('archivo'));

        return back()->with('status', 'Seguimiento DocDigital registrado manualmente.');
    }

    public function signed(Request $request, ContratoRespaldo $contrato, GestionarDocumentacionContrato $accion): RedirectResponse
    {
        $datos = $request->validate([
            'autoridad_declarada' => ['required', 'string', 'max:255'],
            'fecha_firma_declarada' => ['required', 'date_format:Y-m-d'],
            'archivo' => ['required', 'file', 'max:10240', 'mimes:pdf'],
        ]);
        $accion->registrarFirma($contrato, $request->user(), $datos['autoridad_declarada'], $datos['fecha_firma_declarada'], $request->file('archivo'));

        return back()->with('status', 'PDF y datos de firma declarada registrados. El contrato aún no está formalizado.');
    }

    public function formalize(FormalizarContratoRequest $request, ContratoRespaldo $contrato, FormalizarContrato $accion): RedirectResponse
    {
        $accion->ejecutar($contrato, $request->user(), $request->validated());

        return back()->with('status', 'Contratación formalizada. Respaldo consumido íntegramente. La jefatura receptora debe confirmar la incorporación.');
    }

    public function returnForCorrection(Request $request, ContratoRespaldo $contrato, GestionarContratosRespaldo $accion): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:2000']]);
        $accion->transitar($contrato, $request->user(), 'DEVOLVER_DOCUMENTO', $datos['motivo']);

        return back()->with('status', 'Contrato devuelto para corrección; las versiones anteriores se conservaron.');
    }

    public function document(ContratoRespaldo $contrato, DocumentoGenerado $documento): StreamedResponse
    {
        Gate::authorize('viewGeneratedDocument', [$contrato, $documento]);
        abort_unless($documento->tramite_id === $contrato->tramite_id, 404);
        $adjunto = $documento->adjunto;
        abort_unless($adjunto !== null && Storage::disk('private')->exists($adjunto->storage_path), 404);

        if (request()->boolean('descargar')) {
            return Storage::disk('private')->download($adjunto->storage_path, $adjunto->original_name, ['Cache-Control' => 'no-store, private']);
        }

        return Storage::disk('private')->response($adjunto->storage_path, $adjunto->original_name, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$adjunto->original_name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function attachment(ContratoRespaldo $contrato, TramiteAdjunto $adjunto): StreamedResponse
    {
        Gate::authorize('viewDocumentAttachment', [$contrato, $adjunto]);
        abort_unless($adjunto->tramite_id === $contrato->tramite_id && $adjunto->mime_type === 'application/pdf'
            && Storage::disk('private')->exists($adjunto->storage_path), 404);

        if (request()->boolean('visualizar')) {
            return Storage::disk('private')->response($adjunto->storage_path, $adjunto->original_name, [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$adjunto->original_name.'"',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        return Storage::disk('private')->download($adjunto->storage_path, $adjunto->original_name, ['Cache-Control' => 'no-store, private']);
    }
}
