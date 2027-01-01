<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud;

use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

/**
 * The player's HTML.
 */
final class Player
{
    public static function render(string $url, int $seconds, string $title, string $site, string $label, string $accent): string
    {
        $e     = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $t     = static fn (string $key): string => $e(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_' . $key));
        $style = preg_match('/^#[0-9a-f]{3,8}$/i', $accent) ? ' style="--lbra-accent:' . $accent . '"' : '';
        $meta  = $seconds > 0 ? $e(Text::sprintf('PLG_SYSTEM_LAZYBIRDREADALOUD_MINUTES', (int) ceil($seconds / 60))) : '';
        $total = $seconds > 0 ? sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60) : '';

        return <<<HTML
<div class="lbra" data-lbra data-duration="{$seconds}" data-title="{$e($title)}" data-site="{$e($site)}" data-play="{$t('PLAY')}" data-pause="{$t('PAUSE')}"{$style} role="group" aria-label="{$e($label)}"><button type="button" class="lbra__play" data-lbra-play aria-label="{$t('PLAY')}"><svg class="lbra__icon lbra__icon--play" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11-6.86a1 1 0 0 0 0-1.7l-11-6.86A1 1 0 0 0 8 5.14Z"/></svg><svg class="lbra__icon lbra__icon--pause" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 4h3a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Zm7 0h3a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-3a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z"/></svg><span class="lbra__spinner" aria-hidden="true"></span></button><span class="lbra__main"><span class="lbra__head"><span class="lbra__title">{$e($label)}</span><span class="lbra__meta">{$meta}</span></span><input class="lbra__seek" type="range" min="0" max="1000" step="1" value="0" data-lbra-seek aria-label="{$t('SEEK')}" disabled><span class="lbra__foot"><span class="lbra__time" data-lbra-time>0:00</span><span class="lbra__tools"><button type="button" class="lbra__tool" data-lbra-skip="-10" aria-label="{$t('BACK')}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5V2L7 6l5 4V7a6 6 0 1 1-6 6H4a8 8 0 1 0 8-8Z"/></svg><span>10</span></button><button type="button" class="lbra__tool lbra__speed" data-lbra-speed aria-label="{$t('SPEED')}">1×</button><button type="button" class="lbra__tool" data-lbra-skip="10" aria-label="{$t('FORWARD')}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5V2l5 4-5 4V7a6 6 0 1 0 6 6h2a8 8 0 1 1-8-8Z"/></svg><span>10</span></button></span><span class="lbra__total" data-lbra-total>{$total}</span></span></span><audio class="lbra__audio" controls preload="none" src="{$e($url)}"></audio></div><!--/lbra-->
HTML;
    }
}
