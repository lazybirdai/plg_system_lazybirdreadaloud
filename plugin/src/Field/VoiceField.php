<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Registry\Registry;
use Lazybird\Plugin\System\LazybirdReadAloud\Extension\LazybirdReadAloud;
use Lazybird\Plugin\System\LazybirdReadAloud\Narrator;

\defined('_JEXEC') or die;

/**
 * A voice, found by name or language and heard before choosing. Stored as "id|name".
 */
final class VoiceField extends FormField
{
    protected $type = 'Voice';

    protected function getInput(): string
    {
        $inherit = (string) $this->element['inherit'] === 'true';
        $plugin  = PluginHelper::getPlugin('system', 'lazybirdreadaloud');

        if (!$plugin) {
            return '<p class="mb-0">' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE_ENABLE_FIRST') . '</p>'
                . '<input type="hidden" name="' . $this->name . '" value="' . $this->escape((string) $this->value) . '">';
        }

        $default = (string) ((new Registry($plugin->params))->get('voice') ?: Narrator::DEFAULT_VOICE);
        $name    = explode('|', (string) $this->value, 2)[1] ?? '';
        $site    = Text::sprintf('PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE_SITE', explode('|', $default, 2)[1] ?? '');

        $document = Factory::getApplication()->getDocument();
        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_lazybirdreadaloud');
        $document->getWebAssetManager()->usePreset('plg_system_lazybirdreadaloud.voice');
        $document->addScriptOptions('lazybird.voice', ['url' => LazybirdReadAloud::ajaxUrl()]);
        $document->addScriptOptions('csrf.token', Session::getFormToken());

        foreach (['VOICE_LOADING', 'VOICE_NONE', 'VOICE_YOURS', 'VOICE_SAMPLE', 'VOICE_STOP', 'ERROR_SERVER'] as $key) {
            Text::script('PLG_SYSTEM_LAZYBIRDREADALOUD_' . $key);
        }

        $reset = $inherit
            ? '<button type="button" class="btn btn-link" data-lb-reset' . ($name === '' ? ' hidden' : '') . '>' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE_RESET') . '</button>'
            : '';

        return '<div class="lb-voice" data-lb-voice data-site="' . $this->escape($site) . '">'
            . '<input type="hidden" name="' . $this->name . '" value="' . $this->escape((string) $this->value) . '">'
            . '<div class="lb-voice__now"><strong data-lb-name>' . $this->escape($name !== '' ? $name : $site) . '</strong>'
            . '<button type="button" class="btn btn-secondary btn-sm" id="' . $this->id . '" data-lb-change aria-expanded="false">' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE_CHANGE') . '</button>' . $reset . '</div>'
            . '<div class="lb-voice__find" data-lb-find hidden>'
            . '<input type="search" class="form-control" autocomplete="off" data-lb-search placeholder="' . $this->escape(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE_SEARCH')) . '" aria-label="' . $this->escape(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE_SEARCH')) . '">'
            . '<p class="lb-voice__note" data-lb-note role="status"></p><ul class="lb-voice__list" data-lb-list></ul></div></div>';
    }

    public function filter($value, $group = null, ?Registry $input = null)
    {
        $value = trim(strip_tags((string) $value));

        return preg_match('/^[A-Za-z0-9:_-]{1,120}\|[^\x00-\x1F"<>]{0,200}$/u', $value) ? $value : '';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
