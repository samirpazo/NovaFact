<?php

namespace App\Support;

final class ArtifactPath
{
    public static function directory(string $ruc, string $issueDate, string $documentType, string $series): string
    {
        $cleanDate = substr($issueDate, 0, 10);
        $year = preg_match('/^\d{4}/', $cleanDate, $ym) ? $ym[0] : date('Y');
        $month = preg_match('/^\d{4}-(\d{2})/', $cleanDate, $mm) ? $mm[1] : date('m');

        return sprintf('facturacion/%s/%s/%s/%s/%s', $ruc, $year, $month, $documentType, strtoupper($series));
    }

    public static function baseName(string $ruc, string $documentType, string $series, int|string $correlative): string
    {
        $padded = ctype_digit((string) $correlative)
            ? sprintf('%08d', (int) $correlative)
            : (string) $correlative;

        return sprintf('%s-%s-%s-%s', $ruc, $documentType, strtoupper($series), $padded);
    }

    public static function xml(string $ruc, string $issueDate, string $documentType, string $series, int|string $correlative): string
    {
        return self::directory($ruc, $issueDate, $documentType, $series).'/'.self::baseName($ruc, $documentType, $series, $correlative).'.xml';
    }

    public static function pdf(string $ruc, string $issueDate, string $documentType, string $series, int|string $correlative): string
    {
        return self::directory($ruc, $issueDate, $documentType, $series).'/'.self::baseName($ruc, $documentType, $series, $correlative).'.pdf';
    }

    public static function zip(string $ruc, string $issueDate, string $documentType, string $series, int|string $correlative): string
    {
        return self::directory($ruc, $issueDate, $documentType, $series).'/'.self::baseName($ruc, $documentType, $series, $correlative).'.zip';
    }

    public static function cdr(string $ruc, string $issueDate, string $documentType, string $series, int|string $correlative): string
    {
        return self::directory($ruc, $issueDate, $documentType, $series).'/R-'.self::baseName($ruc, $documentType, $series, $correlative).'.zip';
    }
}
