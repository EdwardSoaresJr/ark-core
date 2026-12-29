<?php

namespace App\Ark\Operations\Documents;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Browsershot\Browsershot;
use Symfony\Component\Process\Exception\LogicException as ProcessLogicException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Throwable;

class HeadlessChromiumPdfRenderer implements PdfRenderer
{
    public const VIEW = 'operations.documents.pdf.document';

    public function __construct(
        private readonly EstimateDocumentPdfSnapshot $pdfSnapshot,
    ) {}

    public function renderEstimate(EstimateDocument $document): string
    {
        return PdfGenerationGate::run(fn (): string => $this->renderEstimateNow($document));
    }

    private function renderEstimateNow(EstimateDocument $document): string
    {
        $preservedInvoiceStatus = $document->isInvoice() ? $document->status : null;

        if (! $document->isInvoice()) {
            $document->forceFill([
                'status' => 'generating',
            ])->save();
        }

        $path = DocumentPdfPath::for($document);
        $absolutePath = $this->prepareEstimateOutputPath($path);
        $html = view(self::VIEW, [
            'document' => $document,
            'snapshot' => $this->pdfSnapshot->resolve($document),
        ])->render();

        try {
            $this->assertRuntimeIsReady();
            // Readers of the stored PDF never see a partly written file.
            $temporaryPath = $absolutePath.'.rendering-'.bin2hex(random_bytes(6)).'.pdf';
            $this->browser($html)->savePdf($temporaryPath);
            @chmod($temporaryPath, 0664);
            if (! @rename($temporaryPath, $absolutePath)) {
                throw new \RuntimeException('Rendered PDF could not be moved into place.');
            }
        } catch (Throwable $exception) {
            if (isset($temporaryPath)) {
                @unlink($temporaryPath);
            }

            if (! $document->isInvoice()) {
                $document->forceFill([
                    'status' => 'failed',
                ])->save();
            }

            $processOutput = $this->processErrorOutput($exception);

            Log::error('Estimate PDF generation failed.', [
                'document_id' => $document->id,
                'repair_order_id' => $document->repair_order_id,
                'pdf_path' => $path,
                'absolute_path' => $absolutePath,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'process_stderr' => $processOutput !== '' ? mb_substr($processOutput, 0, 2000) : null,
            ]);

            if ($this->isProcessSpawnFailure($exception)) {
                throw new PdfRuntimeUnavailable($exception->getMessage(), previous: $exception);
            }

            throw $exception;
        }

        $attributes = [
            'pdf_path' => $path,
            'generated_at' => $document->generated_at ?? now(),
            'needs_pdf_refresh' => false,
            'pdf_refreshed_at' => now(),
        ];

        if ($document->isInvoice()) {
            $attributes['status'] = $preservedInvoiceStatus;
        } else {
            $attributes['status'] = 'generated';
        }

        $document->forceFill($attributes)->save();

        return $path;
    }

    private function assertRuntimeIsReady(): void
    {
        if (! PdfRuntimePaths::processSpawningAvailable()) {
            throw new PdfRuntimeUnavailable(
                'Estimate PDF runtime cannot spawn processes (exec/proc_open disabled). Native PHP PDF engine will be used.'
            );
        }

        $node = config('services.pdf.node_binary');
        $chrome = config('services.pdf.chrome_path');

        if (! is_string($node) || $node === '' || ! is_executable($node)) {
            throw new PdfRuntimeUnavailable('Estimate PDF runtime is missing Node. Set PDF_NODE_BINARY or run install-pdf-runtime.');
        }

        if (! is_string($chrome) || $chrome === '' || ! is_executable($chrome)) {
            throw new PdfRuntimeUnavailable('Estimate PDF runtime is missing Chromium. Set PDF_CHROME_PATH or run: npx puppeteer browsers install chrome-headless-shell');
        }
    }

    private function processErrorOutput(Throwable $exception): string
    {
        if (! method_exists($exception, 'getProcess')) {
            return '';
        }

        try {
            $process = $exception->getProcess();
            if ($process === null || ! $process->isStarted()) {
                return '';
            }

            return trim((string) $process->getErrorOutput());
        } catch (Throwable) {
            return '';
        }
    }

    private function isProcessSpawnFailure(Throwable $exception): bool
    {
        if ($exception instanceof ProcessFailedException || $exception instanceof ProcessLogicException) {
            return true;
        }

        $previous = $exception->getPrevious();
        if ($previous instanceof ProcessFailedException || $previous instanceof ProcessLogicException) {
            return true;
        }

        $message = $exception->getMessage().' '.$this->processErrorOutput($exception);

        return str_contains($message, 'proc_open')
            || str_contains($message, 'posix_spawn')
            || str_contains($message, 'exec()')
            || str_contains($message, 'Unable to launch the browser')
            || str_contains($message, 'browser.cjs');
    }

    private function browser(string $html): Browsershot
    {
        $browser = Browsershot::html($html)
            ->format('Letter')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(PdfGenerationGate::timeoutSeconds());

        if ($nodeBinary = config('services.pdf.node_binary')) {
            $browser->setNodeBinary((string) $nodeBinary);
        }

        if ($npmBinary = config('services.pdf.npm_binary')) {
            $browser->setNpmBinary((string) $npmBinary);
        }

        if ($chromePath = config('services.pdf.chrome_path')) {
            $browser->setChromePath((string) $chromePath);
        }

        $includePath = config('services.pdf.include_path');
        if (is_string($includePath) && $includePath !== '' && preg_match('/[\s;`$|&<>"\'\\\\]/', $includePath) !== 1) {
            $browser->setIncludePath($includePath);
        }

        if (config('services.pdf.no_sandbox')) {
            $browser->noSandbox();
        }

        $environment = array_filter([
            'PUPPETEER_CACHE_DIR' => env('PUPPETEER_CACHE_DIR'),
        ]);

        if ($environment !== []) {
            $browser->setEnvironmentOptions($environment);
        }

        return $browser;
    }

    private function prepareEstimateOutputPath(string $path): string
    {
        $directory = dirname($path);
        Storage::disk('local')->makeDirectory($directory, 0775);
        $absoluteDirectory = Storage::disk('local')->path($directory);
        @chmod($absoluteDirectory, 02775);

        return Storage::disk('local')->path($path);
    }
}
