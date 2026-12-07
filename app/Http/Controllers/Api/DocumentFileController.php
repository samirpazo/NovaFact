<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\ApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentFileController extends Controller
{
    private const COLUMNS = [
        'pdf' => 'McrPdfPath',
        'xml' => 'McrXmlPath',
        'zip' => 'McrZipPath',
        'cdr' => 'McrCdrPath',
    ];

    public function downloadByName(Request $request, string $tipo, string $nombre): StreamedResponse|JsonResponse
    {
        if (! isset(self::COLUMNS[$tipo]) || $nombre !== basename($nombre)) {
            return response()->json(['message' => 'Archivo inválido'], 400);
        }
        $column = self::COLUMNS[$tipo];
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $nombre);
        $path = ApiScope::from($request)->documents(DB::table('McrDocument'))
            ->whereNotNull($column)
            ->where(function ($query) use ($column, $nombre, $escaped): void {
                $query->where($column, $nombre)->orWhere($column, 'like', '%/'.$escaped);
            })
            ->value($column);
        if (! is_string($path) || basename($path) !== $nombre) {
            return response()->json(['message' => 'Archivo no encontrado'], 404);
        }

        return $this->streamStoredArtifact($path, $tipo, $nombre);
    }

    public function downloadByDocument(Request $request, int $documentId, string $tipo): StreamedResponse|JsonResponse
    {
        if (! isset(self::COLUMNS[$tipo])) {
            return response()->json(['message' => 'Archivo inválido'], 400);
        }
        $column = self::COLUMNS[$tipo];
        $path = ApiScope::from($request)->documents(DB::table('McrDocument'))
            ->where('McrDocumentID', $documentId)
            ->value($column);
        if (! is_string($path) || $path === '') {
            return response()->json(['message' => 'Archivo no encontrado'], 404);
        }

        return $this->streamStoredArtifact($path, $tipo, basename($path));
    }

    private function streamStoredArtifact(string $path, string $tipo, string $nombre): StreamedResponse|JsonResponse
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return response()->json(['message' => 'Archivo no encontrado'], 404);
        }

        $mime = match ($tipo) {
            'pdf' => 'application/pdf',
            'xml' => 'application/xml; charset=UTF-8',
            'zip', 'cdr' => 'application/zip',
        };

        return response()->streamDownload(
            static function () use ($disk, $path): void {
                $stream = $disk->readStream($path);
                if (is_resource($stream)) {
                    fpassthru($stream);
                    fclose($stream);
                }
            },
            $nombre,
            ['Content-Type' => $mime]
        );
    }
}
