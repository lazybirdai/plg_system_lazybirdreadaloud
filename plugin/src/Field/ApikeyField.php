<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud\Field;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Lazybird\Plugin\System\LazybirdReadAloud\Client;

\defined('_JEXEC') or die;

/**
 * The API key. The saved key is never sent to the browser: an empty box keeps it.
 */
final class ApikeyField extends FormField
{
    protected $type = 'Apikey';

    private const REMOVE = '-';

    protected function getInput(): string
    {
        $link = '<a href="https://www.lazybird.app/studio/settings/developer" target="_blank" rel="noopener">' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_API_KEY_GET') . '</a>';

        if (Client::environmentKey() !== '') {
            return '<p class="mb-0">' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_API_KEY_SERVER') . '</p>';
        }

        $saved = $this->saved();
        $hint  = $saved !== '' ? Text::sprintf('PLG_SYSTEM_LAZYBIRDREADALOUD_API_KEY_SAVED', substr($saved, -4)) : '';
        $html  = '<input type="password" class="form-control" autocomplete="new-password" spellcheck="false" id="' . $this->id . '" name="' . $this->name . '" value="" placeholder="' . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . '">';

        if ($saved !== '') {
            return $html . '<div class="form-check mt-2"><input type="checkbox" class="form-check-input" id="' . $this->id . '_remove" name="' . $this->name . '" value="' . self::REMOVE . '"><label class="form-check-label" for="' . $this->id . '_remove">' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_API_KEY_REMOVE') . '</label></div>';
        }

        return $html . '<div class="form-text">' . $link . '</div>';
    }

    public function filter($value, $group = null, ?Registry $input = null)
    {
        $value = trim((string) $value);

        return match ($value) {
            ''           => $this->saved(),
            self::REMOVE => '',
            default      => preg_replace('/[^\x21-\x7E]/', '', $value),
        };
    }

    public function validate($value, $group = null, ?Registry $input = null)
    {
        $value = (string) $value;

        if ($value === '' || $value === $this->saved()) {
            return true;
        }

        try {
            (new Client($value))->account();
        } catch (\RuntimeException $error) {
            return new \UnexpectedValueException($error->getMessage());
        }

        return true;
    }

    /**
     * The key in the database, also while the plugin is still turned off.
     */
    private function saved(): string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('lazybirdreadaloud'));

        return (string) (new Registry($db->setQuery($query)->loadResult() ?: '{}'))->get('api_key', '');
    }
}
