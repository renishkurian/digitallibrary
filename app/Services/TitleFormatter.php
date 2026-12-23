<?php

namespace App\Services;

use App\Models\Comic;

/**
 * Turns a PDF file name into a readable title:
 *   vanitha_21_11_2026.pdf                      -> Vanitha 21 November 2026
 *   Superman 034 (2026) (Digital) (Pyrate-DCP)  -> Superman 034 (2026)
 *
 * "sure" is false when the name holds something the rules cannot read. Those names are
 * the ones worth asking the AI about.
 */
class TitleFormatter
{
    private const MONTHS = '(?:january|february|march|april|may|june|july|august|auguest|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sept|sep|oct|nov|dec)';

    private const SMALL_WORDS = ['a', 'an', 'and', 'as', 'at', 'by', 'for', 'from', 'in', 'of', 'on', 'or', 'the', 'to', 'with'];

    /** @return array{title: string, sure: bool} */
    public static function format(string $filename): array
    {
        $name = self::clean($filename);
        $dated = self::splitDate($name);

        if ($dated) {
            [$before, $date, $after] = $dated;
            $before = trim($before, " \t-.,");
            $after = trim($after, " \t-.,()");
            $title = trim(self::capitalise($before) . ' ' . $date);

            if ($after !== '') {
                $title .= ' (' . preg_replace('/\bpart(\d)/i', 'part $1', $after) . ')';
            }

            return [
                'title' => self::limit($title),
                // A lone number is a repeat download ("__1"); other loose numbers are a puzzle.
                'sure' => self::hasWord($before) && (bool) preg_match('/^(?:\d|[^\d]*|(?:issue|part|no)\s*\d+.*)$/iu', $after),
            ];
        }

        $title = self::capitalise(self::dropReleaseTags($name));
        $leftoverDate = preg_match('/\b(?:1\d|20)\d\d[\s.\-]+(?:\S+\s+)?\d{1,2}$|\b\d{1,2}[\s.\-]+(?:1\d|20)\d\d$/u', $title)
            // A month and a bare year that still did not make a date: "2018 November 62 11"
            || (preg_match('/\b' . self::MONTHS . '\b/i', $title) && preg_match('/(?<!\()\b(?:1\d|20)\d\d\b(?!\))/', $title));

        return [
            'title' => self::limit($title ?: $name),
            // "51 001 (2026)" and "M.A.S.K. 001 (2026)" are complete although they hold no word.
            'sure' => (self::hasWord($title) || preg_match('/\((?:19|20)\d\d\)$/', $title))
                && !$leftoverDate
                // Lower case "unknown" is a download site's filler, "Lands Unknown" is a title.
                && !preg_match('/\bunknown\b/', $name)
                && !preg_match('/\d{6,}|www\.|\.(?:com|net|org|in)\b|^(?:content|document|scan|untitled|file|download)\b[\s\d()]*$/i', $title),
        ];
    }

    /** True while the title is still one made from the file name, not one typed by a person. */
    public static function isAutomatic(string $title, string $filename): bool
    {
        $stem = pathinfo($filename, PATHINFO_FILENAME);

        // How sync, upload and earlier versions of these rules wrote titles.
        $spaced = trim(preg_replace('/[-_\s]+/', ' ', $stem));
        $dashed = trim(preg_replace('/[_\s]+/', ' ', $stem));

        return $title === ''
            || in_array($title, [$stem, $spaced, self::capitalise($spaced), self::capitalise($dashed)], true)
            || $title === self::format($filename)['title'];
    }

    private static function clean(string $filename): string
    {
        $name = preg_replace('/(?:\.pdf)+$/i', '', trim($filename));
        // Phone scanner stamps: "രാമായണംpdf_240925_130522"
        $name = preg_replace('/(?:pdf)?_\d{6}_\d{6}$/i', '', $name);
        // Balarama files from one download site start with a stray "w".
        $name = preg_replace('/^wbalarama(?=_|$)/', 'balarama', $name);
        // The same kind of site writes "series_unknown_story" when it has no issue date.
        $name = preg_replace('/(?:_unknown)+(?=$|__?\d+$)/', '', $name);
        $name = preg_replace('/(?<=[^_])(?:_unknown)+_(?=[^_\d])/', ' - ', $name);
        $name = preg_replace('/(?<![a-z])cotober(?![a-z])/i', 'October', $name);
        // "storytime_04_2024" and "storytime_2023_03" name a month, "Handbook_2024_2" does not.
        if (preg_match('/^([^A-Z ]+)_(?:(0[1-9]|1[0-2])_(20\d\d)|(20\d\d)_(0[1-9]|1[0-2]))$/', $name, $m)
            && !preg_match('/\d$|(?<![a-z])' . self::MONTHS . '(?![a-z])/i', $m[1])) {
            $month = (int) ($m[2] ?: $m[5]);
            $name = $m[1] . '_' . date('F', mktime(0, 0, 0, $month, 1)) . '_' . ($m[3] ?: $m[4]);
        }
        // "A Queen_s Necklace" lost its apostrophe to the file system.
        $name = preg_replace('/(?<=\p{L})_s(?=[\s_]|$)/u', "'s", $name) ?? $name;
        $name = str_replace('_', ' ', $name);
        // "Trading-Volatility-Colin-Bennet": dashes standing in for spaces, unlike "Spider-Man"
        if (!str_contains($name, ' ') && substr_count($name, '-') > 1) {
            $name = str_replace('-', ' ', $name);
        }
        $name = preg_replace('/(?<=\S)- | -(?=\S)/', ' - ', $name);
        $name = preg_replace('/(?: unknown)+$/', '', trim($name));

        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /** @return array{0: string, 1: string, 2: string}|null text before, readable date, text after */
    private static function splitDate(string $name): ?array
    {
        $m = self::MONTHS;
        $s = '[\s.,\/\-]+';
        $d = '\d{1,2}(?:st|nd|rd|th)?';

        $patterns = [
            "$m{$s}$d{$s}$d{$s}\d{4}" => 'range',
            "$m{$s}$d{$s}\d{4}" => 'day',
            "$d{$s}$m{$s}\d{4}" => 'day',
            "\d{4}{$s}(?:$m|\d{1,2}){$s}$d" => 'day',
            "$d{$s}$d{$s}\d{4}" => 'day',
            "$m{$s}\d{4}" => 'month',
            "\d{4}{$s}$m" => 'month',
        ];

        foreach ($patterns as $pattern => $kind) {
            if (!preg_match('/(?<![\p{L}\p{N}])' . $pattern . '(?![\p{L}\p{N}])/iu', $name, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            [$text, $at] = $match[0];
            if (!$date = Comic::parseDateFromFilename($text)) {
                continue;
            }

            // "2018 November 62" is only good for a month: do not claim the 1st.
            preg_match_all('/\d+/', $text, $numbers);
            if ($kind !== 'month' && !in_array($date->day, array_map('intval', $numbers[0]), true)) {
                continue;
            }

            $label = $date->format($kind === 'month' ? 'F Y' : 'j F Y');
            if ($kind === 'range') {
                $label = $date->day . '–' . (int) $numbers[0][1] . ' ' . $date->format('F Y');
            }

            return [substr($name, 0, $at), $label, substr($name, $at + strlen($text))];
        }

        return null;
    }

    /** Scanner and release-group tags follow the year: "(2026) (Digital) (Shan-Empire)". */
    private static function dropReleaseTags(string $name): string
    {
        if (preg_match('/^(.*?\((?:19|20)\d\d\))(.*)$/u', $name, $m)) {
            $rest = preg_replace('/\((?!\s*(?:of|part|vol|chapter)\b)[^()]*\)/i', '', $m[2]);
            $name = $m[1] . $rest;
        } else {
            $name = preg_replace('/\((?:[^()]*\b(?:digital|empire|dcp|c2c)\b[^()]*)\)/i', '', $name);
        }

        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /** Only names typed entirely in lower case need capitals; "G.I. Joe" is left alone. */
    private static function capitalise(string $text): string
    {
        if (preg_match('/\p{Lu}/u', $text)) {
            // "balarama April 01"
            return preg_replace_callback('/^[a-z]+(?= )/', fn($m) => ucfirst($m[0]), $text);
        }

        $words = explode(' ', $text);
        foreach ($words as $i => $word) {
            if ($i === 0 || $words[$i - 1] === '-' || !in_array($word, self::SMALL_WORDS, true)) {
                $words[$i] = mb_strtoupper(mb_substr($word, 0, 1)) . mb_substr($word, 1);
            }
        }

        return implode(' ', $words);
    }

    private static function hasWord(string $text): bool
    {
        return (bool) preg_match('/[\p{L}\p{M}]{2,}/u', $text);
    }

    private static function limit(string $title): string
    {
        return mb_substr($title, 0, 255);
    }
}
