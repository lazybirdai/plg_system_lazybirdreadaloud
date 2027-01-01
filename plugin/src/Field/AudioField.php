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
use Joomla\CMS\Session\Session;
use Joomla\Registry\Registry;
use Lazybird\Plugin\System\LazybirdReadAloud\Extension\LazybirdReadAloud;

\defined('_JEXEC') or die;

/**
 * The article's audio, with the button that makes it. Saves nothing with the form.
 */
final class AudioField extends FormField
{
    protected $type = 'Audio';

    protected function getInput(): string
    {
        $id = (int) $this->form->getValue('id');

        if ($id < 1) {
            return '<p class="mb-0">' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_SAVE_FIRST') . '</p>';
        }

        $document = Factory::getApplication()->getDocument();
        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_lazybirdreadaloud');
        $document->getWebAssetManager()->usePreset('plg_system_lazybirdreadaloud.article');
        $document->addScriptOptions('lazybird.article', ['url' => LazybirdReadAloud::ajaxUrl(), 'id' => $id]);
        $document->addScriptOptions('csrf.token', Session::getFormToken());

        foreach (['MAKE', 'MAKE_AGAIN', 'MAKING', 'WAITING', 'NONE_YET', 'READY', 'OUTDATED', 'CHARACTERS', 'REMOVE_CONFIRM', 'ERROR_SERVER'] as $key) {
            Text::script('PLG_SYSTEM_LAZYBIRDREADALOUD_' . $key);
        }

        return '<div class="lb-audio" data-lb-audio><p data-lb-status role="status"></p><audio controls preload="none" data-lb-player hidden></audio>'
            . '<div class="lb-audio__actions"><button type="button" class="btn btn-primary" data-lb-make disabled>' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_MAKE') . '</button>'
            . '<button type="button" class="btn btn-outline-danger" data-lb-remove hidden>' . Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_REMOVE') . '</button></div>'
            . '<p class="form-text" data-lb-note></p></div>';
    }

    public function filter($value, $group = null, ?Registry $input = null)
    {
        return null;
    }
}
