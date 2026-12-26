<?php

namespace App\\Services\\CvProcessing;

use App\\Models\\CandidateDocument;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\Support\\Str;
use RuntimeException;
use ZipArchive;

/**
 * Creates a new, metadata-free DOCX draft from extracted text.
 * It intentionally does not mark the draft approved or recruiter-accessible.
 */
class DocxAnonymizedDraftGenerator
{
    public function generate(CandidateDocument $document, string $extractedText): array
    {
        if (strtolower(pathinfo($document->original_path, PATHINFO_EXTENSION)) !== 'docx') {
            return ['status' => 'review_required', 'reason_code' => 'source_not_docx', 'recruiter_accessible' => false];
        }

        $profile = $document->candidateProfile()->with('identity')->first();
        if (!$profile || !$profile->identity) {
            return ['status' => 'blocked', 'reason_code' => 'identity_record_missing', 'recruiter_accessible' => false];
        }

        $text = $this->redact($extractedText, $profile->identity);
        if (mb_strlen(trim($text)) < 80) {
            return ['status' => 'review_required', 'reason_code' => 'insufficient_sanitized_text', 'recruiter_accessible' => false];
        }

        if (!class_exists(ZipArchive::class)) {
            return ['status' => 'review_required', 'reason_code' => 'zip_extension_unavailable', 'recruiter_accessible' => false];
        }

        $diskName = config('talentmatch.private_cv_disk', 'local');
        if ($diskName === 'public' || config("filesystems.disks.{$diskName}.visibility") === 'public'
            || config("filesystems.disks.{$diskName}.driver") !== 'local') {
            throw new RuntimeException('CV draft disk must be private and local.');
        }

        $filename = Str::uuid()->toString() . '.docx';
        $relativePath = 'candidate-cvs/' . $profile->id . '/anonymized-drafts/' . $filename;
        $absolutePath = Storage::disk($diskName)->path($relativePath);
        $directory = dirname($absolutePath);

        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create private draft directory.');
        }

        $zip = new ZipArchive();
        if ($zip->open($absolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create anonymized DOCX draft.');
        }

        try {
            $zip->addFromString('[Content_Types].xml', $this->contentTypes());
            $zip->addFromString('_rels/.rels', $this->relationships());
            $zip->addFromString('word/document.xml', $this->documentXml($text));
        } finally {
            $zip->close();
        }

        @chmod($absolutePath, 0600);

        return [
            'status' => 'manual_review_required',
            'disk' => $diskName,
            'path' => $relativePath,
            'sha256' => hash_file('sha256', $absolutePath),
            'automated_clearance' => false,
            'recruiter_accessible' => false,
            'warning' => 'Draft rebuilt from extracted body text only. Headers, footers, tables, images, comments and embedded objects may be omitted. Human review is mandatory.',
        ];
    }

    private function redact(string $text, $identity): string
    {
        $values = [
            $this->decrypt($identity->first_name_encrypted),
            $this->decrypt($identity->last_name_encrypted),
            $this->decrypt($identity->email_encrypted),
            $this->decrypt($identity->phone_encrypted),
            $this->decrypt($identity->address_encrypted),
        ];

        foreach ($values as $value) {
            if (!$value || mb_strlen(trim($value)) < 3) {
                continue;
            }

            $text = str_ireplace(trim($value), '[INFORMATION PERSONNELLE MASQUÉE]', $text);
        }

        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\\.[A-Z]{2,}/iu', '[EMAIL MASQUÉ]', $text) ?? $text;
        $text = preg_replace('/(?:https?:\\/\\/|www\\.)[^\\s<>]+/iu', '[LIEN MASQUÉ]', $text) ?? $text;
        $text = preg_replace('/(?:\\+?\\d[\\d .()\\/-]{7,}\\d)/u', '[TÉLÉPHONE MASQUÉ]', $text) ?? $text;

        return trim($text);
    }

    private function decrypt(?string $value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\\Throwable) {
            return null;
        }
    }

    private function documentXml(string $text): string
    {
        $paragraphs = preg_split('/\\R+/u', $text) ?: [$text];
        $body = '';
        foreach ($paragraphs as $paragraph) {
            $escaped = htmlspecialchars(trim($paragraph), ENT_XML1 | ENT_COMPAT, 'UTF-8');
            $body .= '<w:p><w:r><w:t xml:space="preserve">' . $escaped . '</w:t></w:r></w:p>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr>'
            . '</w:body></w:document>';
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>';
    }

    private function relationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }
}
