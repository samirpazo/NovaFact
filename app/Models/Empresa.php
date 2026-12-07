<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    protected $table = 'McrCompanyConfig';

    protected $primaryKey = 'McrCompanyConfigID';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'McrSolPassword' => 'encrypted',
            'McrCertificatePassword' => 'encrypted',
            'McrClientSecret' => 'encrypted',
            'McrIsActive' => 'boolean',
            'McrSpecialTaxRegime' => 'boolean',
            'SecStatus' => 'boolean',
        ];
    }

    public function effectiveTaxRate(): float
    {
        $igv = (float) ($this->McrIgvRate ?? 18);
        $ipm = (float) ($this->McrIpmRate ?? 0);

        return $ipm > 0 ? round($igv + $ipm, 4) : $igv;
    }
}
