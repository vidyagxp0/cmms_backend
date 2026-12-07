<?php

namespace App\Helpers;

use Closure;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use Illuminate\Support\Facades\Log;

class PdfHelper
{
    /* Generate PDF using the shared API with optional legacy rendering */
    public static function generate(string $view, array $data, string $fileName, array $options, Closure $legacy)
    {
        if (!config('services.pdf.enabled', true) || (($options['master'] ?? false) && !config('services.pdf.master_enabled', true))) {
            return $legacy();
        }

        try {
            $url = config('services.pdf.url');
            if (!$url) {
                throw new RuntimeException('PDF API URL is not configured.');
            }

            $html = view($view, $data)->render();
            /* Request paper orientation through print CSS */
            $orientation = ($options['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
            $style = '<style>@page { size: A4 ' . $orientation . '; }</style>';
            $html = preg_match('/<\/head\s*>/i', $html)
                ? preg_replace('/<\/head\s*>/i', $style . '</head>', $html, 1)
                : $style . $html;

            $response = Http::timeout((int) config('services.pdf.timeout', 600))
                ->accept('application/pdf')
                ->asJson()
                ->post($url, [
                    'htmlContent' => $html,
                    'recordNumber' => $options['recordNumber'] ?? 'Not Generated',
                    'printedBy' => auth()->user()?->name ?? 'System',
                    'printedOn' => now()->format('d/m/Y H:i:s'),
                    'reportTitle' => $options['reportTitle'] ?? '',
                    'heading' => $options['heading'] ?? '',
                    'reportCompany' => config('services.pdf.company', 'shilpa'),
                ]);

                /* Validate PDF API response */
                if (!$response->ok() || !str_starts_with($response->body(), '%PDF-')) {
                    Log::error('PDF API generation failed', [
                        'view' => $view,
                        'status' => $response->status(),
                        'content_type' => $response->header('Content-Type'),
                        'response_size' => strlen($response->body()),
                        'html_size_kb' => round(strlen($html) / 1024, 2),
                        'orientation' => $orientation,
                        'memory_usage_mb' => round(memory_get_usage(true) / 1048576, 2),
                        'response_body' => substr($response->body(), 0, 2000),
                    ]);

                    throw new RuntimeException(
                        'PDF API generation failed. Status: ' . $response->status()
                    );
                }

            $fileName = preg_replace('/[^A-Za-z0-9._-]/', '-', $fileName);
            return response($response->body(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $fileName . '"',
                'Cache-Control' => 'private, no-store',
            ]);
        } catch (Throwable $e) {
            if (!config('services.pdf.fallback', true)) {
                throw $e;
            }
            report($e);
            return $legacy();
        }
    }
}
