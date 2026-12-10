<?php

namespace App\Support;

/**
 * Turbo keeps every head stylesheet it has seen unless it is marked data-turbo-track="dynamic",
 * so page-specific CSS pushed into the head would otherwise pile up across visits.
 */
class TurboHead
{
    public static function dynamic(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }

        return preg_replace_callback(
            '/<(style|link)\b(?![^>]*data-turbo-track)([^>]*)>/i',
            function (array $match) {
                if (strtolower($match[1]) === 'link' && ! preg_match('/rel\s*=\s*["\']?stylesheet/i', $match[2])) {
                    return $match[0];
                }

                return '<'.$match[1].' data-turbo-track="dynamic"'.$match[2].'>';
            },
            $html
        ) ?? $html;
    }
}
