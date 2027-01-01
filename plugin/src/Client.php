<?php

/**
 * @package     Lazybird.ReadAloud
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lazybird\Plugin\System\LazybirdReadAloud;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Http\HttpFactory;

\defined('_JEXEC') or die;

/**
 * Small client for the Lazybird API. Docs: https://www.lazybird.app/docs/api-reference
 */
final class Client
{
    private const BASE = 'https://api.lazybird.app/v2';

    public function __construct(private readonly string $key)
    {
    }

    /**
     * The key to use: the server's LAZYBIRD_API_KEY if there is one, otherwise the saved one.
     */
    public static function resolveKey(string $saved): string
    {
        return self::environmentKey() ?: trim($saved);
    }

    public static function environmentKey(): string
    {
        return trim((string) (getenv('LAZYBIRD_API_KEY') ?: ''));
    }

    /**
     * @return  array{email: string, plan: string, credits: ?int}
     */
    public function account(): array
    {
        $me = $this->json('/me');

        return [
            'email'   => (string) ($me['email'] ?? ''),
            'plan'    => (string) ($me['plan']['name'] ?? ''),
            'credits' => isset($me['credits']['remaining']) ? (int) $me['credits']['remaining'] : null,
        ];
    }

    /**
     * Voices matching a search: the account's own first, then the library's.
     */
    public function voices(string $search): array
    {
        $query = ['limit' => 30];

        if ($search !== '') {
            $query['q'] = mb_substr($search, 0, 100);
        }

        $data = $this->json('/voices?' . http_build_query($query));
        $seen = [];
        $list = [];

        foreach (['myVoices' => true, 'library' => false] as $section => $mine) {
            foreach ($data[$section] ?? [] as $voice) {
                $id = (string) ($voice['id'] ?? '');

                if ($id === '' || isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $list[]    = [
                    'id'          => $id,
                    'name'        => (string) ($voice['displayName'] ?? ''),
                    'description' => (string) ($voice['description'] ?? ''),
                    'language'    => (string) ($voice['language'] ?? ''),
                    'sample'      => (string) ($voice['previewUrl'] ?? ''),
                    'mine'        => $mine,
                ];
            }
        }

        return $list;
    }

    /**
     * Turn text into an MP3. Long text is split and joined by Lazybird.
     *
     * @return  string  The MP3 bytes.
     */
    public function speak(string $voiceId, string $text): string
    {
        $body = ['voiceId' => $voiceId, 'text' => $text];

        try {
            $audio = $this->request('/generate-speech', $body, 300, 'audio/mpeg');
        } catch (\RuntimeException $error) {
            // A hiccup on Lazybird's side is usually over in seconds. Anything else needs a person.
            if ($error->getCode() < 500) {
                throw $error;
            }

            sleep(3);
            $audio = $this->request('/generate-speech', $body, 300, 'audio/mpeg');
        }

        if (\strlen($audio) < 100) {
            throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_NO_AUDIO'));
        }

        return $audio;
    }

    /**
     * The proxy from Joomla's global configuration, if the site uses one.
     */
    private static function proxy(): array
    {
        $app = Factory::getApplication();

        if (!$app->get('proxy_enable')) {
            return [];
        }

        $options = [CURLOPT_PROXY => $app->get('proxy_host') . ':' . $app->get('proxy_port')];

        if ($user = $app->get('proxy_user')) {
            $options[CURLOPT_PROXYUSERPWD] = $user . ':' . $app->get('proxy_pass');
        }

        return $options;
    }

    private function json(string $path): array
    {
        $data = json_decode($this->request($path), true);

        if (!\is_array($data)) {
            throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_SERVER'));
        }

        return $data;
    }

    private function request(string $path, ?array $body = null, int $timeout = 20, string $accept = 'application/json'): string
    {
        $headers = [
            'X-API-Key'  => $this->key,
            'Accept'     => $accept,
            'User-Agent' => 'lazybird-read-aloud',
        ];

        try {
            $http = (new HttpFactory())->getHttp(['follow_location' => false, 'transport.curl' => self::proxy()]);

            if ($body === null) {
                $response = $http->get(self::BASE . $path, $headers, $timeout);
            } else {
                $headers['Content-Type'] = 'application/json';
                $response                = $http->post(self::BASE . $path, json_encode($body, JSON_THROW_ON_ERROR), $headers, $timeout);
            }
        } catch (\Throwable) {
            throw new \RuntimeException(Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_UNREACHABLE'));
        }

        $status = (int) $response->getStatusCode();
        $answer = (string) $response->getBody();

        if ($status >= 200 && $status < 300) {
            return $answer;
        }

        $error  = json_decode($answer, true);
        $code   = \is_array($error) ? (string) ($error['code'] ?? '') : '';
        $detail = \is_array($error) && \is_string($error['error'] ?? null) ? $error['error'] : '';

        throw new \RuntimeException(match (true) {
            $status === 401                     => Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_KEY'),
            $code === 'chars_consumed_limit'    => Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_CREDITS'),
            $status === 429                     => Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_BUSY'),
            $status < 500 && $detail !== ''     => Text::sprintf('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_SAID', $detail),
            default                             => Text::_('PLG_SYSTEM_LAZYBIRDREADALOUD_ERROR_SERVER'),
        }, $status);
    }
}
