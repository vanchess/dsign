<?php
declare(strict_types=1);

namespace App\Services;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;

use Illuminate\Support\Facades\Storage;

class PdfService {

    private const MAX_SAFE_COMMAND_LENGTH = 120 * 1024;

    public function createDocument($outfile, $lines, $params) {
        $listW = $params['listW'];
        $listH = $params['listH'];
        $fontName = $params['fontName'];
        $color = $params['color'];
        $fontSize = $params['fontSize'];
        $perPage = $params['perPage'];

        $postscript = [
            'gs',
            '-o', Storage::path($outfile),
            '-sDEVICE=pdfwrite',
            '-g'.$listW.'0x'.$listH.'0',
            '-c',
            $this->setRgbColor($color),
            $this->setFont($fontName,$fontSize)
        ];

        $textX = 35;
        $textY = $listH - 30;
        $lineSpacing = 12;
        $textOffset = 0;

        $i = 0;
        foreach ($lines as $l) {
            $i++;
            if ($i % $perPage === 0) {
                $textOffset = 0;
                $postscript[] = '-c';
                $postscript[] = 'showpage';
                $postscript[] = $this->setRgbColor($color);
                $postscript[] = $this->setFont($fontName,$fontSize);
            }
            $postscript[] = $this->fillText($l, $textX, $textY - $textOffset);
            $textOffset += $lineSpacing;
        }
        $postscript[] = '-c';
        $postscript[] = 'showpage';

        $processCreateSmallStamp = new Process($postscript);

        // Keep the existing execution path unchanged while the command is safely below
        // the Linux single-argument limit used by the shell.
        if (strlen($processCreateSmallStamp->getCommandLine()) <= self::MAX_SAFE_COMMAND_LENGTH) {
            $processCreateSmallStamp->run();

            if (!$processCreateSmallStamp->isSuccessful()) {
                throw new ProcessFailedException($processCreateSmallStamp);
            }

            return;
        }

        // For a large document, keep the same PostScript program but pass it to
        // Ghostscript through a temporary file instead of the command line.
        $tmpPostscriptFile = tempnam(sys_get_temp_dir(), 'pdf_');

        if ($tmpPostscriptFile === false) {
            throw new \RuntimeException('Unable to create temporary PostScript file.');
        }

        try {
            $script = [];

            // Items 0..5 are Ghostscript executable/options. From item 6 onward,
            // the array contains PostScript commands and repeated CLI-only -c markers.
            foreach (array_slice($postscript, 6) as $part) {
                if ($part !== '-c') {
                    $script[] = $part;
                }
            }

            if (file_put_contents($tmpPostscriptFile, implode(PHP_EOL, $script).PHP_EOL) === false) {
                throw new \RuntimeException('Unable to write temporary PostScript file.');
            }

            $processCreateSmallStamp = new Process([
                'gs',
                '-o', Storage::path($outfile),
                '-sDEVICE=pdfwrite',
                '-g'.$listW.'0x'.$listH.'0',
                '-f', $tmpPostscriptFile
            ]);

            $processCreateSmallStamp->run();

            if (!$processCreateSmallStamp->isSuccessful()) {
                throw new ProcessFailedException($processCreateSmallStamp);
            }
        } finally {
            @unlink($tmpPostscriptFile);
        }
    }

    protected function setRgbColor($color) {
        return $color.' setrgbcolor';
    }

    protected function setFont($name, $size = 10) {
        return "{$name} findfont {$size} scalefont setfont";
    }

    protected function fillText($str, $x, $y){
        return "{$x} {$y} moveto {$this->strToPdf($str)} show";
    }

    protected function strToPdf($str) {
        // mb_convert_encoding($text, 'windows-1251', 'utf-8');
        $f = 'UTF-8//IGNORE';
        $t = 'WINDOWS-1251//IGNORE';

        return '<'.\bin2hex(\iconv($f, $t, $str)).'>';
    }
}
