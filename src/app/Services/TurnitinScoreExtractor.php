<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class TurnitinScoreExtractor
{
    public function extract(UploadedFile $file): ?float
    {
        $result = Process::timeout((int) config('research_assistant.document.extraction_timeout'))->run([
            (string) config('research_assistant.document.pdftotext_binary'),
            '-layout', '-enc', 'UTF-8', $file->getPathname(), '-',
        ]);

        if (in_array($result->exitCode(), [126, 127, 9009], true)) {
            throw new RuntimeException('The Turnitin report reader is unavailable.');
        }

        if ($result->failed()) {
            return null;
        }

        return $this->overallScore($result->output());
    }

    private function overallScore(string $text): ?float
    {
        $number = '(\d{1,3}(?:[.,]\d{1,2})?)\h*%';
        $label = '(?:overall\h+similarity(?:\h+score)?|similarity\h+(?:index|score))';
        $separator = '\h*(?::\h*|[–-]\h+)?(?:\R\h*)?';
        $patterns = [
            "/^\h*{$number}{$separator}{$label}\\b/imu",
            "/^\h*(?:Turnitin\h+)?{$label}{$separator}{$number}\h*$/imu",
            // Older Originality Reports align the overall and source percentages in columns.
            "/^\h*{$number}(?:\h+<?\d{1,3}\h*%){1,4}\h*\\R\h*similarity\h+index\\b/imu",
            "/^\h*similarity\h+index\h+(?:internet\h+sources|similarity\h+by\h+source)[^\\r\\n]*\\R\h*{$number}/imu",
        ];

        $score = null;
        foreach (explode("\f", $text) as $page) {
            $page = preg_replace('/\R(?:\h*\R)*/u', "\n", $page) ?? '';
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $page, $matches);
                foreach ($matches[1] as $value) {
                    $candidate = (float) str_replace(',', '.', $value);
                    if ($candidate > 100 || ($score !== null && $score !== $candidate)) {
                        return null;
                    }
                    $score = $candidate;
                }
            }
        }

        return $score;
    }
}
