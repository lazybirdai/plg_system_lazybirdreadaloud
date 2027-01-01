<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud\Extension;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Content\AfterDisplayEvent;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Event\Model\AfterChangeStateEvent;
use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Lazybird\Plugin\System\LazybirdReadAloud\Client;
use Lazybird\Plugin\System\LazybirdReadAloud\Narrator;
use Lazybird\Plugin\System\LazybirdReadAloud\Player;

\defined('_JEXEC') or die;

/**
 * Gives articles an audio version and a player.
 */
final class LazybirdReadAloud extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    private const TAG = '{lazybird}';

    protected $autoloadLanguage = true;

    private ?Narrator $narrator = null;

    /** @var array<int, true> Articles whose text places the player itself. */
    private array $placed = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm'   => 'addArticleTab',
            'onContentAfterSave'     => 'articleSaved',
            'onContentChangeState'   => 'articlesChanged',
            'onContentAfterDelete'   => 'articleDeleted',
            'onContentPrepare'       => 'placeTag',
            'onContentBeforeDisplay' => 'showBefore',
            'onContentAfterDisplay'  => 'showAfter',
            'onBeforeCompileHead'    => 'startQueue',
            'onAjaxLazybirdreadaloud' => 'answer',
        ];
    }

    private function narrator(): Narrator
    {
        return $this->narrator ??= new Narrator($this->getDatabase(), $this->params);
    }

    public function addArticleTab(PrepareFormEvent $event): void
    {
        $form = $event->getForm();

        if ($form->getName() !== 'com_content.article') {
            return;
        }

        $form->load(<<<'XML'
<form>
	<fields name="attribs" addfieldprefix="Lazybird\Plugin\System\LazybirdReadAloud\Field">
		<fieldset name="lazybird" label="PLG_SYSTEM_LAZYBIRDREADALOUD_TAB">
			<field name="lazybird_panel" type="audio" label="PLG_SYSTEM_LAZYBIRDREADALOUD_AUDIO" />
			<field name="lazybird_voice" type="voice" label="PLG_SYSTEM_LAZYBIRDREADALOUD_VOICE" default="" inherit="true" />
			<field name="lazybird_off" type="radio" layout="joomla.form.field.radio.switcher" label="PLG_SYSTEM_LAZYBIRDREADALOUD_OFF" description="PLG_SYSTEM_LAZYBIRDREADALOUD_OFF_DESC" default="0" filter="integer">
				<option value="0">JNO</option>
				<option value="1">JYES</option>
			</field>
		</fieldset>
	</fields>
</form>
XML);
    }

    public function articleSaved(AfterSaveEvent $event): void
    {
        if (\in_array($event->getContext(), ['com_content.article', 'com_content.form'], true)) {
            $this->queue([(int) $event->getItem()->id]);
        }
    }

    public function articlesChanged(AfterChangeStateEvent $event): void
    {
        if ($event->getContext() === 'com_content.article' && $event->getValue() === 1) {
            $this->queue($event->getPks());
        }
    }

    private function queue(array $ids): void
    {
        if (!$this->params->get('auto', 0)) {
            return;
        }

        foreach ($ids as $id) {
            if ($article = $this->article((int) $id)) {
                $this->narrator()->queueIfNeeded($article);
            }
        }
    }

    public function articleDeleted(AfterDeleteEvent $event): void
    {
        if ($event->getContext() === 'com_content.article') {
            $this->narrator()->remove((int) $event->getItem()->id);
        }
    }

    /**
     * Put the player where the text says {lazybird}, and take the tag out everywhere else.
     */
    public function placeTag(ContentPrepareEvent $event): void
    {
        $item = $event->getItem();

        if (!\is_string($item->text ?? null) || !str_contains($item->text, self::TAG)) {
            return;
        }

        $player = '';

        if ($event->getContext() === 'com_content.article' && !empty($item->id) && $this->getApplication()->isClient('site')) {
            $this->placed[(int) $item->id] = true;
            $player = $this->player($item);
        }

        $first      = strpos($item->text, self::TAG);
        $item->text = substr_replace($item->text, $player, $first, \strlen(self::TAG));
        $item->text = str_replace(self::TAG, '', $item->text);
        // A tag on its own line leaves the player inside a paragraph, which isn't valid HTML.
        $item->text = preg_replace('#<p>\s*(<div class="lbra".*?</div><!--/lbra-->|)\s*</p>#s', '$1', $item->text) ?? $item->text;
    }

    public function showBefore(BeforeDisplayEvent $event): void
    {
        $this->show($event, 'before');
    }

    public function showAfter(AfterDisplayEvent $event): void
    {
        $this->show($event, 'after');
    }

    private function show(BeforeDisplayEvent|AfterDisplayEvent $event, string $place): void
    {
        $item = $event->getItem();

        if (
            $event->getContext() !== 'com_content.article' || $this->params->get('placement', 'before') !== $place
            || empty($item->id) || isset($this->placed[(int) $item->id]) || !$this->getApplication()->isClient('site')
        ) {
            return;
        }

        if ($html = $this->player($item)) {
            $event->addResult($html);
        }
    }

    private function player(object $article): string
    {
        $document = $this->getApplication()->getDocument();

        if (!$document instanceof HtmlDocument || $this->narrator()->isOff($article)) {
            return '';
        }

        $state = $this->narrator()->state((int) $article->id);

        if ($state['file'] === '') {
            return '';
        }

        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_lazybirdreadaloud');
        $document->getWebAssetManager()->usePreset('plg_system_lazybirdreadaloud.player');

        return Player::render(
            Uri::root() . $state['file'],
            $state['duration'],
            (string) ($article->title ?? ''),
            (string) $this->getApplication()->get('sitename', ''),
            trim((string) $this->params->get('label', '')) ?: Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_LISTEN'),
            (string) $this->params->get('accent', '')
        );
    }

    /**
     * Audio takes longer than saving should, so the page after the save makes it in the background.
     */
    public function startQueue(): void
    {
        $app      = $this->getApplication();
        $document = $app->getDocument();

        if (!$this->params->get('auto', 0) || !$document instanceof HtmlDocument || !$app->getIdentity()?->id) {
            return;
        }

        $ids = array_values(array_filter($this->narrator()->queued(), fn (int $id): bool => $this->canEdit($id)));

        if ($ids === []) {
            return;
        }

        $this->script('queue', ['queue' => $ids]);
    }

    /**
     * Load one of our admin scripts with the address and words it needs.
     */
    private function script(string $name, array $options = []): void
    {
        $document = $this->getApplication()->getDocument();
        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_lazybirdreadaloud');
        $document->getWebAssetManager()->useScript('plg_system_lazybirdreadaloud.' . $name);
        $document->addScriptOptions('lazybird.' . $name, $options + ['url' => self::ajaxUrl()]);
        Session::getFormToken();
        $document->addScriptOptions('csrf.token', Session::getFormToken());
    }

    public static function ajaxUrl(): string
    {
        return Uri::base(true) . '/index.php?option=com_ajax&group=system&plugin=lazybirdreadaloud&format=json';
    }

    /**
     * Requests from the article form and the settings.
     */
    public function answer(AjaxEvent $event): void
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        if (!$user || $user->guest || !Session::checkToken('request')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $input = $app->getInput();
        $task  = $input->getCmd('task');

        if ($task === 'voices') {
            if (!$user->authorise('core.create', 'com_content') && !$user->authorise('core.edit', 'com_content') && !$user->authorise('core.edit.own', 'com_content')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            $key = $this->narrator()->key();

            if ($key === '') {
                throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_NO_KEY'));
            }

            $event->addResult((new Client($key))->voices(trim($input->getString('q', ''))));

            return;
        }

        $id      = $input->getInt('id');
        $article = $this->article($id);

        if (!$article || !$this->canEdit($id)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if ($task !== 'status' && $input->getMethod() !== 'POST') {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 405);
        }

        // Making audio takes a while: don't hold up the editor's other pages.
        $app->getSession()->close();

        match ($task) {
            'status'   => null,
            'generate' => $this->narrator()->generate($article),
            'remove'   => $this->narrator()->remove($id),
            default    => throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400),
        };

        $event->addResult(self::summary($this->narrator(), $article));
    }

    /**
     * What the article form shows about the audio.
     */
    public static function summary(Narrator $narrator, object $article): array
    {
        $state = $narrator->state((int) $article->id);
        $plan  = $narrator->plan($article);

        return [
            'status'     => $state['status'],
            'url'        => $state['file'] !== '' ? Uri::root() . $state['file'] : '',
            'voice'      => $state['voice_name'],
            'error'      => $state['status'] === 'error' ? $state['error'] : '',
            'outdated'   => $state['file'] !== '' && $state['hash'] !== $plan['hash'],
            'characters' => mb_strlen($plan['text']),
        ];
    }

    private function article(int $id): ?object
    {
        if ($id < 1) {
            return null;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'introtext', 'fulltext', 'attribs', 'state', 'catid', 'created_by']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    private function canEdit(int $id): bool
    {
        $user  = $this->getApplication()->getIdentity();
        $asset = 'com_content.article.' . $id;

        return $user->authorise('core.edit', $asset)
            || ($user->authorise('core.edit.own', $asset) && (int) ($this->article($id)->created_by ?? 0) === (int) $user->id);
    }
}
