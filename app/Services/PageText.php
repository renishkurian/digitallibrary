<?php

namespace App\Services;

use Symfony\Component\Process\Process;

/** The words on one page of a PDF, in the order a person would read them. */
class PageText
{
    // Story text scores about 85; lettering inside drawings, mostly misread, about 40.
    private const SURE = 65;

    // A page is read when this share of its words is on lines that are sure.
    private const MIN_READABLE = 0.7;

    // On such a page a doubtful line is still mostly right, and leaving it out loses the thread.
    private const MIN_CONFIDENCE = 45;

    private const MIN_LETTERS = 12;

    /** Empty when the page has nothing worth reading aloud. */
    public function read(string $pdf, int $page): string
    {
        $stored = $this->run(['pdftotext', '-f', $page, '-l', $page, $pdf, '-'], 30);
        $text = $this->isTrustworthy($stored) ? $this->join(preg_split('/\R/u', $stored)) : $this->recognise($pdf, $page);

        return preg_match_all('/\p{L}/u', $text) >= self::MIN_LETTERS ? $text : '';
    }

    /**
     * Many PDFs store text that looks right on the page but is scrambled underneath,
     * so stored text is used only when it is clean and recognisably a language.
     */
    public function isTrustworthy(string $text): bool
    {
        $letters = preg_match_all('/\p{L}/u', $text);
        if (!mb_check_encoding($text, 'UTF-8') || $letters < 40) {
            return false;
        }
        if (preg_match('/[^\p{Malayalam}\p{Latin}\p{Common}\p{Inherited}]|[\x{FFFD}\p{Co}]/u', $text)) {
            return false;
        }
        if (preg_match_all('/\p{Malayalam}/u', $text) > $letters / 2) {
            return true;
        }

        // Old Malayalam fonts store Latin letters, which are not English either.
        $words = preg_match_all('/[A-Za-z]+/', $text);
        $common = preg_match_all('/\b(the|and|of|to|a|in|is|it|you|i|for|that|on|with)\b/i', $text);

        return $words > 0 && $common / $words >= 0.1;
    }

    private function recognise(string $pdf, int $page): string
    {
        $image = tempnam(sys_get_temp_dir(), 'ocr_');
        try {
            $this->run(['pdftoppm', '-f', $page, '-l', $page, '-scale-to', 2000, '-jpeg', '-singlefile', $pdf, $image], 60);
            $tsv = $this->run(['tesseract', "$image.jpg", '-', '-l', config('comics.audio.ocr_languages'), '--psm', 3, 'tsv'], 120);
        } finally {
            @unlink($image);
            @unlink("$image.jpg");
        }

        return $this->fromTsv($tsv);
    }

    /** Turns Tesseract's word list into text, leaving out what it was unsure about. */
    public function fromTsv(string $tsv): string
    {
        // Not \R: without the u flag it also splits inside the letter അ.
        $rows = array_map(fn($row) => explode("\t", $row), explode("\n", str_replace("\r", '', $tsv)));
        $all = implode(' ', array_map(fn($c) => $c[11] ?? '', $rows));
        $malayalam = preg_match_all('/\p{Malayalam}/u', $all) > preg_match_all('/\p{Latin}/u', $all);

        $lines = [];
        foreach ($rows as $c) {
            if (count($c) < 12 || $c[0] !== '5' || !preg_match('/[\p{L}\p{N}]/u', $c[11])) {
                continue;
            }
            // On a Malayalam page, doubtful Latin letters are bits of drawing.
            if ($malayalam && $c[10] < 80 && !preg_match('/\p{Malayalam}/u', $c[11])) {
                continue;
            }
            [$left, $top, $width, $height] = array_map('intval', array_slice($c, 6, 4));
            $key = "$c[2]-$c[3]-$c[4]";
            $part = count($lines[$key] ?? []) - 1;
            // Neighbouring columns are sometimes taken for one long line.
            if ($part < 0 || $left - $lines[$key][$part]['right'] > 1.1 * max($height, $lines[$key][$part]['height'])) {
                $lines[$key][++$part] = ['left' => $left, 'top' => $top, 'right' => 0, 'bottom' => 0, 'height' => 0, 'words' => [], 'scores' => []];
            }
            $line = &$lines[$key][$part];
            $line['top'] = min($line['top'], $top);
            $line['right'] = max($line['right'], $left + $width);
            $line['bottom'] = max($line['bottom'], $top + $height);
            $line['height'] = max($line['height'], $height);
            $line['words'][] = $c[11];
            $line['scores'][] = (float) $c[10];
            unset($line);
        }

        $lines = array_merge([], ...array_values($lines));
        $above = fn($least) => array_filter($lines, fn($l) => array_sum($l['scores']) / count($l['scores']) >= $least);

        // Mostly misread, as comic strips are: the scraps left over make no sense aloud.
        $words = fn($set) => array_sum(array_map(fn($l) => count($l['words']), $set));
        if ($words($above(self::SURE)) < $words($lines) * self::MIN_READABLE) {
            return '';
        }

        return $this->join(array_map(fn($l) => implode(' ', $l['words']), $this->inReadingOrder(array_values($above(self::MIN_CONFIDENCE)))));
    }

    /** Columns left to right, and where there are none, blocks from top to bottom. */
    private function inReadingOrder(array $lines): array
    {
        if (count($lines) < 2) {
            return $lines;
        }
        foreach ([['left', 'right'], ['top', 'bottom']] as [$from, $to]) {
            usort($lines, fn($a, $b) => $a[$from] <=> $b[$from]);
            $end = $lines[0][$to];
            $cut = null;
            $widest = 0;
            foreach ($lines as $i => $line) {
                if ($line[$from] - $end > $widest) {
                    [$cut, $widest] = [$i, $line[$from] - $end];
                }
                $end = max($end, $line[$to]);
            }
            if ($cut) {
                return [...$this->inReadingOrder(array_slice($lines, 0, $cut)), ...$this->inReadingOrder(array_slice($lines, $cut))];
            }
        }

        return $lines;
    }

    /** One flowing text, with words that were split over two lines put back together. */
    public function join(array $lines): string
    {
        $text = '';
        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $this->modernise($line)));
            if ($line === '' || preg_match('/^[\p{N}\p{P}\p{S}\s]+$/u', $line)) {
                continue; // page numbers and stray marks
            }
            if (preg_match('/\p{Latin}-$/u', $text)) {
                $text = substr($text, 0, -1) . $line;
            } else {
                $text .= ($text === '' || $this->continuesWord($text, $line) ? '' : ' ') . $line;
            }
        }

        return $text;
    }

    /**
     * Malayalam magazines break words without a hyphen. No Malayalam word starts with a
     * vowel sign, a doubled consonant, or these letters, so such a line finishes the last one.
     */
    private function continuesWord(string $before, string $line): bool
    {
        return preg_match('/\p{Malayalam}$/u', $before)
            && preg_match('/^(?:\p{M}|[ൺൻർൽൾൿണളഴങ]|([ക-ഹ])്\1|റ്റ|ന്റ|ഞ്ച|മ്പ|ണ്ട|ന്ത)/u', $line);
    }

    /** Tesseract writes final consonants the old way, with invisible joiners. */
    private function modernise(string $text): string
    {
        $zwj = "\u{200D}";

        return str_replace(
            ["ണ്$zwj", "ന്$zwj", "ര്$zwj", "ല്$zwj", "ള്$zwj", "ക്$zwj", $zwj, "\u{200C}", '|'],
            ['ൺ', 'ൻ', 'ർ', 'ൽ', 'ൾ', 'ൿ', '', '', ''],
            $text
        );
    }

    private function run(array $command, int $timeout): string
    {
        // One thread each: Tesseract is not faster with more on a Raspberry Pi, only hotter.
        $process = new Process(array_map('strval', $command), null, ['OMP_THREAD_LIMIT' => '1']);

        return $process->setTimeout($timeout)->mustRun()->getOutput();
    }
}
