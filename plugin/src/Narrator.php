<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Makes and keeps the audio of articles.
 *
 * The audio is made once for each version of an article's text and voice, and played from this site.
 * Visitors never cause a request to Lazybird, so nobody can spend credits by pressing play.
 */
final class Narrator
{
    public const DEFAULT_VOICE = 'tgJ2Hes6DauwTg8kFrRPLN|Elyssia';

    private const TABLE = '#__lazybird_readaloud';
    private const DIR   = 'images/lazybird';
    /** A run that hasn't finished after this long has died, and no longer blocks a new one. */
    private const STALE_SECONDS = 600;
    private const EMPTY = ['status' => 'none', 'hash' => '', 'file' => '', 'duration' => 0, 'voice_name' => '', 'error' => '', 'updated' => 0];

    public function __construct(private readonly DatabaseInterface $db, private readonly Registry $params)
    {
    }

    public function key(): string
    {
        return Client::resolveKey((string) $this->params->get('api_key', ''));
    }

    public function state(int $articleId): array
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);
        $row   = $this->db->setQuery($query)->loadAssoc();

        if (!$row) {
            return self::EMPTY;
        }

        $row['duration'] = (int) $row['duration'];
        $row['updated']  = (int) $row['updated'];

        if ($row['status'] === 'generating' && $row['updated'] < time() - self::STALE_SECONDS) {
            $row['status'] = $row['file'] !== '' ? 'ready' : 'none';
        }

        if ($row['file'] !== '' && !is_file(JPATH_ROOT . '/' . $row['file'])) {
            $row['file'] = $row['hash'] = '';
            $row['status'] = $row['status'] === 'ready' ? 'none' : $row['status'];
        }

        return $row;
    }

    /**
     * The words, voice and fingerprint of an article's audio as it would be made now.
     *
     * @return  array{text: string, voiceId: string, voiceName: string, hash: string}
     */
    public function plan(object $article): array
    {
        $attribs = new Registry($article->attribs ?? '');
        $voice   = (string) ($attribs->get('lazybird_voice') ?: $this->params->get('voice') ?: self::DEFAULT_VOICE);

        [$id, $name] = array_pad(explode('|', $voice, 2), 2, '');

        $text = Speech::fromHtml(
            ($article->introtext ?? '') . "\n" . ($article->fulltext ?? ''),
            $this->params->get('read_title', 1) ? (string) ($article->title ?? '') : ''
        );

        return ['text' => $text, 'voiceId' => $id, 'voiceName' => $name, 'hash' => hash('sha256', $id . "\n" . $text)];
    }

    public function isOff(object $article): bool
    {
        return (bool) (new Registry($article->attribs ?? ''))->get('lazybird_off', 0);
    }

    /**
     * After an article is saved or published: line its audio up to be made, if it changed.
     */
    public function queueIfNeeded(object $article): void
    {
        $id         = (int) $article->id;
        $categories = array_filter(array_map('intval', (array) $this->params->get('catids', [])));

        if (
            !$this->params->get('auto', 0) || $this->key() === '' || (int) ($article->state ?? 0) !== 1 || $this->isOff($article)
            || ($categories && !\in_array((int) $article->catid, $categories, true))
        ) {
            return;
        }

        $plan  = $this->plan($article);
        $state = $this->state($id);

        if ($plan['text'] === '' || $state['status'] === 'generating' || ($state['file'] !== '' && $state['hash'] === $plan['hash'])) {
            return;
        }

        $this->save($id, ['status' => 'queued', 'error' => '']);
    }

    /**
     * @return  int[]  Articles waiting for their audio, oldest first.
     */
    public function queued(): array
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('article_id'))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('status') . ' = ' . $this->db->quote('queued'))
            ->order($this->db->quoteName('updated') . ' ASC');

        return array_map('intval', $this->db->setQuery($query, 0, 20)->loadColumn());
    }

    /**
     * Make the article's audio now, unless it's already up to date.
     */
    public function generate(object $article): array
    {
        $id  = (int) $article->id;
        $key = $this->key();

        if ($key === '') {
            throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_NO_KEY'));
        }

        $plan  = $this->plan($article);
        $state = $this->state($id);

        if ($plan['text'] === '') {
            $this->save($id, ['status' => $state['file'] !== '' ? 'ready' : 'none']);

            throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_NO_TEXT'));
        }

        if ($state['file'] !== '' && $state['hash'] === $plan['hash']) {
            $this->save($id, ['status' => 'ready', 'error' => '']);

            return $this->state($id);
        }

        if (!$this->claim($id)) {
            throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_ALREADY'));
        }

        // Keep going if the editor moves to another page.
        ignore_user_abort(true);

        if (\function_exists('set_time_limit')) {
            @set_time_limit(330);
        }

        try {
            $audio = (new Client($key))->speak($plan['voiceId'], $plan['text']);
            $file  = self::DIR . '/' . $id . '-' . substr($plan['hash'], 0, 16) . '.mp3';

            if (
                (!is_dir(JPATH_ROOT . '/' . self::DIR) && !Folder::create(JPATH_ROOT . '/' . self::DIR))
                || !File::write(JPATH_ROOT . '/' . $file, $audio)
            ) {
                throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_SAVE'));
            }
        } catch (\Throwable $error) {
            $message = $error instanceof \RuntimeException ? $error->getMessage() : Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_SAVE');
            $this->save($id, ['status' => 'error', 'error' => mb_substr($message, 0, 500)]);

            throw new \RuntimeException($message, 0, $error);
        }

        $this->save($id, [
            'status'     => 'ready',
            'hash'       => $plan['hash'],
            'file'       => $file,
            'duration'   => Speech::duration($audio),
            'voice_name' => mb_substr($plan['voiceName'], 0, 255),
            'error'      => '',
        ]);

        if ($state['file'] !== $file) {
            $this->deleteFile($state['file']);
        }

        $this->cleanCache();

        return $this->state($id);
    }

    /**
     * Forget an article's audio and delete its file.
     */
    public function remove(int $articleId): void
    {
        $this->deleteFile($this->state($articleId)['file']);

        $query = $this->db->createQuery()
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
        $this->cleanCache();
    }

    /**
     * Mark the article as being worked on. False when another request already is.
     */
    private function claim(int $id): bool
    {
        $this->ensureRow($id);

        $now   = time();
        $stale = $now - self::STALE_SECONDS;
        $query = $this->db->createQuery()
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('status') . ' = ' . $this->db->quote('generating'))
            ->set($this->db->quoteName('updated') . ' = :now')
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->where('(' . $this->db->quoteName('status') . ' <> ' . $this->db->quote('generating') . ' OR ' . $this->db->quoteName('updated') . ' < :stale)')
            ->bind(':now', $now, ParameterType::INTEGER)
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':stale', $stale, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        return $this->db->getAffectedRows() === 1;
    }

    private function save(int $id, array $values): void
    {
        $this->ensureRow($id);
        $row = (object) (['article_id' => $id, 'updated' => time()] + $values);
        $this->db->updateObject(self::TABLE, $row, 'article_id');
    }

    private function ensureRow(int $id): void
    {
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        if ($this->db->setQuery($query)->loadResult()) {
            return;
        }

        try {
            $row = (object) ['article_id' => $id, 'status' => 'none', 'updated' => time()];
            $this->db->insertObject(self::TABLE, $row);
        } catch (\RuntimeException) {
            // Another request added it in the meantime.
        }
    }

    private function deleteFile(string $file): void
    {
        // Only ever our own files.
        if (preg_match('#^' . self::DIR . '/\d+-[a-f0-9]{16}\.mp3$#', $file) && is_file(JPATH_ROOT . '/' . $file)) {
            File::delete(JPATH_ROOT . '/' . $file);
        }
    }

    /**
     * Cached pages would keep showing the article without its player.
     */
    private function cleanCache(): void
    {
        $base = Factory::getApplication()->get('cache_path', JPATH_CACHE);

        foreach (['com_content', 'page'] as $group) {
            try {
                Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                    ->createCacheController('callback', ['defaultgroup' => $group, 'cachebase' => $base])
                    ->clean();
            } catch (\Throwable) {
                // The cache clears itself in time.
            }
        }
    }
}
