<?php

namespace App\Http\Requests;

use App\Enums\DespatchReason;
use App\Enums\DespatchTransportMode;
use App\Enums\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGuiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipoDoc' => ['required', Rule::in([
                DocumentType::SenderDespatch->value,
                DocumentType::CarrierDespatch->value,
            ])],
            'external_reference' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'establishment' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'serie' => ['required', 'regex:/^[TV][A-Z0-9]{3}$/'],
            'fechaEmision' => ['required', 'date'],
            'destinatario' => ['required', 'array'],
            'destinatario.tipo_documento' => ['required', 'in:0,1,4,6,7,A'],
            'destinatario.numero_documento' => ['required', 'string', 'max:20'],
            'destinatario.razon_social' => ['required', 'string', 'max:250'],
            'remitente' => ['nullable', 'array'],
            'remitente.tipo_documento' => ['required_with:remitente', 'in:0,1,4,6,7,A'],
            'remitente.numero_documento' => ['required_with:remitente', 'string', 'max:20'],
            'remitente.razon_social' => ['required_with:remitente', 'string', 'max:250'],
            'traslado' => ['required', 'array'],
            'traslado.motivo' => ['required', Rule::enum(DespatchReason::class)],
            'traslado.descripcion_motivo' => ['nullable', 'required_if:traslado.motivo,13', 'string', 'max:250'],
            'traslado.modalidad' => ['required', Rule::enum(DespatchTransportMode::class)],
            'traslado.fecha_inicio' => ['required', 'date'],
            'traslado.peso_bruto' => ['required', 'numeric', 'gt:0'],
            'traslado.unidad_peso' => ['nullable', 'in:KGM,TNE'],
            'traslado.bultos' => ['nullable', 'integer', 'min:1'],
            'traslado.origen' => ['required', 'array'],
            'traslado.origen.ubigeo' => ['required', 'regex:/^\d{6}$/'],
            'traslado.origen.direccion' => ['required', 'string', 'max:500'],
            'traslado.origen.codigo_establecimiento' => ['nullable', 'string', 'max:10'],
            'traslado.origen.ruc' => ['nullable', 'regex:/^\d{11}$/'],
            'traslado.destino' => ['required', 'array'],
            'traslado.destino.ubigeo' => ['required', 'regex:/^\d{6}$/'],
            'traslado.destino.direccion' => ['required', 'string', 'max:500'],
            'traslado.destino.codigo_establecimiento' => ['nullable', 'string', 'max:10'],
            'traslado.destino.ruc' => ['nullable', 'regex:/^\d{11}$/'],
            'traslado.transportista' => ['nullable', 'array'],
            'traslado.conductor' => ['nullable', 'array'],
            'traslado.vehiculo' => ['nullable', 'array'],
            'traslado.puerto' => ['nullable', 'array'],
            'traslado.puerto.codigo' => ['required_with:traslado.puerto', 'string', 'max:10'],
            'traslado.puerto.nombre' => ['required_with:traslado.puerto', 'string', 'max:250'],
            'traslado.aeropuerto' => ['nullable', 'array'],
            'traslado.aeropuerto.codigo' => ['required_with:traslado.aeropuerto', 'string', 'max:10'],
            'traslado.aeropuerto.nombre' => ['required_with:traslado.aeropuerto', 'string', 'max:250'],
            'traslado.contenedores' => ['nullable', 'array'],
            'traslado.contenedores.*' => ['string', 'max:30'],
            'traslado.precinto' => ['nullable', 'string', 'max:50'],
            'traslado.indicadores' => ['nullable', 'array'],
            'traslado.indicadores.*' => ['string', 'max:50'],
            'bienes' => ['required', 'array', 'min:1'],
            'bienes.*.codigo' => ['nullable', 'string', 'max:100'],
            'bienes.*.descripcion' => ['required', 'string', 'max:500'],
            'bienes.*.unidad' => ['required', 'in:KGM,TNE,NIU,ZZ,BX,CS,BG,PK,LTR,MTR'],
            'bienes.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'documentos_relacionados' => ['nullable', 'array'],
            'documentos_relacionados.*.tipo' => ['required', 'string', 'max:5'],
            'documentos_relacionados.*.numero' => ['required', 'string', 'max:50'],
            'documentos_relacionados.*.emisor' => ['nullable', 'string', 'max:20'],
            'documentos_relacionados.*.descripcion' => ['nullable', 'string', 'max:250'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
