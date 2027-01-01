<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud;

\defined('_JEXEC') or die;

/**
 * Turns an article into the words to read out, and measures the audio.
 */
final class Speech
{
    /**
     * Clean text from an article's HTML: no code, images, captions, scripts or plugin tags.
     */
    public static function fromHtml(string $html, string $title = ''): string
    {
        $html = preg_replace('#<!--.*?-->#s', ' ', $html) ?? $html;
        $html = preg_replace('#<(script|style|figure|svg|iframe|pre|code|noscript|audio|video|form)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#\{([a-z][\w-]*)\b[^{}]*\}[^{}]*\{/\1\}|\{/?[a-z][\w-]*(?:\s[^{}]*)?\}#i', ' ', $html) ?? $html;
        $html = preg_replace('#\s+#u', ' ', $html) ?? $html;
        $html = preg_replace('#</(td|th)>\s*<(td|th)\b#i', ', <$2', $html) ?? $html;
        $html = preg_replace('#</(p|h[1-6]|li|blockquote|div|section|dt|dd|tr|ul|ol|table)>|<br\s*/?>|<hr\b[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = [];
        $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('#[\s\x{00A0}\x{200B}]+#u', ' ', $line) ?? $line);

            if ($line !== '' && preg_match('#[\p{L}\p{N}]#u', $line)) {
                $lines[] = self::sentence($line);
            }
        }

        if ($lines === []) {
            return '';
        }

        if ($title !== '') {
            array_unshift($lines, self::sentence($title));
        }

        return implode("\n\n", $lines);
    }

    /**
     * Headings and list items have no full stop, so they'd run into the next line.
     */
    private static function sentence(string $line): string
    {
        return preg_match('#[.!?:;,…。！？।؟]["\')\]”’»]?$#u', $line) ? $line : $line . '.';
    }

    /**
     * Length of an MP3 in seconds, counted from its frames.
     */
    public static function duration(string $mp3): int
    {
        $rates = [
            3 => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320],
            2 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
        ];
        $samples = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]];
        $size    = \strlen($mp3);
        $at      = 0;
        $seconds = 0.0;

        if (str_starts_with($mp3, 'ID3') && $size > 10) {
            $at = 10 + ((\ord($mp3[6]) & 127) << 21 | (\ord($mp3[7]) & 127) << 14 | (\ord($mp3[8]) & 127) << 7 | (\ord($mp3[9]) & 127));
        }

        while ($at + 4 <= $size) {
            $b = \ord($mp3[$at + 1]);
            $c = \ord($mp3[$at + 2]);

            $version = ($b >> 3) & 3;
            $rate    = $c >> 4;
            $hz      = $samples[$version][($c >> 2) & 3] ?? 0;
            $kbps    = $rates[$version === 3 ? 3 : 2][$rate] ?? 0;

            // Not the start of a layer III frame: look one byte on.
            if (\ord($mp3[$at]) !== 255 || ($b & 224) !== 224 || (($b >> 1) & 3) !== 1 || !$hz || !$kbps) {
                $at++;
                continue;
            }

            $perFrame = $version === 3 ? 1152 : 576;
            $seconds += $perFrame / $hz;
            $at      += intdiv(intdiv($perFrame, 8) * $kbps * 1000, $hz) + (($c >> 1) & 1);
        }

        return (int) round($seconds);
    }
}
