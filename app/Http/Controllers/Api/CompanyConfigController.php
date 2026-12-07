<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\ApiScope;
use App\Services\Sunat\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CompanyConfigController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $company = ApiScope::from($request)->company;
        if (! $company) {
            return response()->json(['company' => null]);
        }

        return response()->json(['company' => [
            'id' => $company->McrCompanyConfigID,
            'business_name' => $company->McrBusinessName,
            'trade_name' => $company->McrTradeName,
            'ruc' => $company->McrRuc,
            'address' => $company->McrAddress,
            'phone' => $company->McrPhone,
            'email' => $company->McrEmail,
            'ubigeo' => $company->McrUbigeo,
            'department' => $company->McrDepartment,
            'province' => $company->McrProvince,
            'district' => $company->McrDistrict,
            'urbanization' => $company->McrUrbanization,
            'environment' => $company->McrEnvironment,
            'currency_code' => $company->McrCurrencyCode ?? 'PEN',
            'igv_rate' => (float) ($company->McrIgvRate ?? 18),
            'ipm_rate' => (float) ($company->McrIpmRate ?? 0),
            'total_tax_rate' => (float) ($company->McrTotalTaxRate ?? 18),
            'special_tax_regime' => (bool) ($company->McrSpecialTaxRegime ?? false),
            'has_sol_credentials' => ! empty($company->McrSolUser) && ! empty($company->McrSolPassword),
            'has_gre_oauth' => ! empty($company->McrClientId) && ! empty($company->McrClientSecret),
            'has_certificate' => ! empty($company->McrCertificateName),
            'has_logo' => ! empty($company->McrLogoPath),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:250'],
            'ruc' => ['required', 'regex:/^\d{11}$/'],
            'trade_name' => ['nullable', 'string', 'max:250'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:250'],
            'ubigeo' => ['nullable', 'regex:/^\d{6}$/'],
            'department' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'urbanization' => ['nullable', 'string', 'max:150'],
            'currency_code' => ['required', 'in:PEN,USD'],
            'igv_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'ipm_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'total_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'special_tax_regime' => ['required', 'boolean'],
        ]);
        $data['total_tax_rate'] = (float) $data['igv_rate'] + (float) $data['ipm_rate'];
        $company = ApiScope::from($request)->company;
        if (! $company) {
            return response()->json(['message' => 'No hay una empresa activa configurada.'], 422);
        }
        abort_if($data['ruc'] !== $company->McrRuc && DB::table('McrDocument')->where('McrCompanyConfigID', $company->getKey())->exists(), 409, 'RUC cannot change after document admission.');

        DB::table('McrCompanyConfig')->where('McrCompanyConfigID', $company->McrCompanyConfigID)->update([
            'McrBusinessName' => $data['business_name'],
            'McrRuc' => $data['ruc'],
            'McrTradeName' => $data['trade_name'] ?? null,
            'McrAddress' => $data['address'] ?? null,
            'McrPhone' => $data['phone'] ?? null,
            'McrEmail' => $data['email'] ?? null,
            'McrUbigeo' => $data['ubigeo'] ?? null,
            'McrDepartment' => $data['department'] ?? null,
            'McrProvince' => $data['province'] ?? null,
            'McrDistrict' => $data['district'] ?? null,
            'McrUrbanization' => $data['urbanization'] ?? null,
            'McrCurrencyCode' => $data['currency_code'],
            'McrIgvRate' => $data['igv_rate'],
            'McrIpmRate' => $data['ipm_rate'],
            'McrTotalTaxRate' => $data['total_tax_rate'],
            'McrSpecialTaxRegime' => $data['special_tax_regime'],
            'UpdateDate' => now(),
        ]);

        $company->refresh();

        return $this->show($request);
    }

    public function updateSolCredentials(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sol_user' => ['required', 'string', 'max:100'],
            'sol_password' => ['required', 'string', 'min:4', 'max:250'],
        ]);
        $company = ApiScope::from($request)->company;
        if (! $company) {
            return response()->json(['message' => 'No hay una empresa activa configurada.'], 422);
        }
        $company->McrSolUser = $data['sol_user'];
        $company->McrSolPassword = $data['sol_password'];
        $company->UpdateDate = now();
        $company->save();

        return response()->json(['success' => true, 'has_sol_credentials' => true]);
    }

    public function updateGreCredentials(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        $company = ApiScope::from($request)->company;
        if (! $company) {
            return response()->json(['message' => 'No hay una empresa activa configurada.'], 422);
        }
        $company->McrClientId = trim($data['client_id']);
        $company->McrClientSecret = $data['client_secret'];
        $company->UpdateDate = now();
        $company->save();

        return response()->json(['success' => true, 'has_gre_oauth' => true]);
    }

    public function updateCertificate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'certificate' => ['required', 'file', 'extensions:pfx,p12', 'max:4096'],
            'certificate_password' => ['present', 'nullable', 'string', 'max:250'],
        ]);
        $company = ApiScope::from($request)->company;
        if (! $company) {
            return response()->json(['message' => 'No hay una empresa activa configurada.'], 422);
        }
        $file = $request->file('certificate');
        $name = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
        $file->storeAs('certificates', $name, 'local');
        try {
            $pem = app(CertificateService::class)->getCertificate($name, $data['certificate_password']);
            $certificate = $pem ? openssl_x509_read($pem) : false;
            $key = $pem ? openssl_pkey_get_private($pem) : false;
            if (! $certificate || ! $key || ! openssl_x509_check_private_key($certificate, $key)) {
                throw new \RuntimeException('Invalid signing certificate.');
            }
        } catch (\Throwable) {
            Storage::disk('local')->delete('certificates/'.$name);
            throw ValidationException::withMessages(['certificate' => 'Certificate or password is invalid.']);
        }
        $previousName = $company->McrCertificateName;
        $company->McrCertificateName = $name;
        $company->McrCertificatePassword = $data['certificate_password'];
        $company->UpdateDate = now();
        $company->save();
        if (is_string($previousName) && $previousName !== '' && $previousName !== $name) {
            Storage::disk('local')->delete('certificates/'.$previousName);
        }

        return response()->json(['success' => true, 'has_certificate' => true]);
    }

    public function updateLogo(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512']]);
        $company = ApiScope::from($request)->company;
        if (! $company) {
            return response()->json(['message' => 'No hay una empresa activa configurada.'], 422);
        }
        $file = $request->file('logo');
        $path = $file->storeAs('facturacion/logo', 'company-'.$company->getKey().'-logo.'.$file->extension(), 'local');
        DB::table('McrCompanyConfig')->where('McrCompanyConfigID', $company->McrCompanyConfigID)->update(['McrLogoPath' => $path, 'UpdateDate' => now()]);

        return response()->json(['success' => true]);
    }
}
