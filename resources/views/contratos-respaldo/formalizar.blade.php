<x-documento-desplegable :titulo="$firma ? 'Regularizar firma declarada' : 'Validar memorándum firmado y formalizar'" :abierto="$errors->hasAny(['autoridad_declarada', 'fecha_firma_declarada', 'archivo', 'referencia', 'validar_evidencia', 'documento_generado_id', 'firma_id'])">
    <form method="POST" enctype="multipart/form-data" action="{{ route('contratos-respaldo.documentos.formalizar', $contrato) }}" class="space-y-3">
        @csrf
        <input type="hidden" name="documento_generado_id" value="{{ $vigente->id }}">
        @if($firma)
            <input type="hidden" name="firma_id" value="{{ $firma->id }}">
            <p>Revise el PDF de firma ya registrado, la autoridad y la fecha antes de regularizar esta versión.</p>
        @else
            <label class="block">Autoridad firmante <input class="w-full rounded border" name="autoridad_declarada" value="{{ old('autoridad_declarada') }}" maxlength="255" required></label>
            <label class="block">Fecha de firma <input class="rounded border" type="date" name="fecha_firma_declarada" max="{{ today()->toDateString() }}" value="{{ old('fecha_firma_declarada') }}" required></label>
            <label class="block">Memorándum firmado en DocDigital (PDF, hasta 10 MB) <input type="file" name="archivo" accept="application/pdf" required></label>
        @endif
        <label class="block">Referencia administrativa de DocDigital
            <select name="referencia" class="block w-full rounded border" required>
                <option value="">Seleccione el seguimiento de esta versión</option>
                @foreach($seguimientos->where('metadata.documento_generado_id', $vigente->id)->pluck('metadata.referencia')->unique() as $referencia)
                    <option value="{{ $referencia }}">{{ $referencia }}</option>
                @endforeach
            </select>
        </label>
        <label class="block"><input type="checkbox" name="validar_evidencia" value="1" required> Validé la autoridad, la fecha, la referencia y la correspondencia del PDF firmado con la versión {{ $vigente->version }} vigente.</label>
        <button class="nexo-action">Formalizar y consumir el respaldo completo</button>
    </form>
</x-documento-desplegable>
