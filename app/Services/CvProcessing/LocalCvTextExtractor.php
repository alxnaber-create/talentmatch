<?php

namespace App\Services\CvProcessing;

use App\Models\CandidateDocument;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Extracts text locally only. It never writes an anonymized file and its output
 * must not be exposed to recruiters. Unsupported or uncertain files require review.
 */
class LocalCvTextExtractor
{
    public function extract(CandidateDocument $document): array
    {
        $disk = $document->original_disk;
        $path = $document->original_path;

        if (!$disk || !$path || !\Illuminate\Support\Facades\Storage::disk($disk)->exists($path)) {
            return $this->review('source_missing');
        }

        $absolutePath = \Illuminate\Support\Facades\Storage::disk($disk)->path($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        try {
            if ($extension === 'docx') {
                $text = $this->extractDocx($absolutePath);
            } elseif ($extension === 'pdf') {
                // PDF parsing is deliberately not guessed: install and validate a
                // local parser before enabling this format on the target host.
                return $this->review('pdf_parser_not_configured');
            } else {
                return $this->review('unsupported_format');
            }
        } catch (RuntimeException $exception) {
            return $this->review($exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);
            return $this->review('local_extraction_failed');
        }

        $text = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $text) ?? '');
        if (mb_strlen($text) < 80) {
            return $this->review('insufficient_text_or_scanned_document');
        }

        return [
            'status' => 'extracted_for_review',
            'text' => $text,
            'character_count' => mb_strlen($text),
            'requires_human_review' => true,
            'recruiter_accessible' => false,
        ];
    }

    private function extractDocx(string $filePath): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('zip_extension_unavailable');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('invalid_docx_archive');
        }

        try {
            $documentIndex = $zip->locateName('word/document.xml');
            if ($documentIndex === false) {
                throw new RuntimeException('docx_content_missing_or_too_large');
            }

            // Inspect the uncompressed size before allocating the XML in memory.
            $documentStat = $zip->statIndex($documentIndex);
            if (($documentStat['size'] ?? PHP_INT_MAX) > 10 * 1024 * 1024) {
                throw new RuntimeException('docx_content_missing_or_too_large');
            }

            $xml = $zip->getFromIndex($documentIndex);
            if ($xml === false || strlen($xml) > 10 * 1024 * 1024) {
                throw new RuntimeException('docx_content_missing_or_too_large');
            }

            $dom = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            try {
                if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                    throw new RuntimeException('invalid_docx_xml');
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $nodes = $xpath->query('//w:t');
            $parts = [];
            foreach ($nodes ?: [] as $node) {
                $parts[] = $node->textContent;
            }

            return implode(' ', $parts);
        } finally {
            $zip->close();
        }
    }

    private function review(string $reason): array
    {
        return [
            'status' => 'review_required',
            'reason_code' => $reason,
            'text' => null,
            'character_count' => 0,
            'requires_human_review' => true,
            'recruiter_accessible' => false,
        ];
    }
}
