<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Tracker;

use Piwik\Common;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

/**
 * What a browser sent about a video or recording. Nothing in it can be trusted.
 */
class MediaReport
{
    public const PARAMETER = 'rmm_n';
    public const VIDEO = 1;
    public const AUDIO = 2;
    public const MAX_MEDIA_PER_PAGE = 20;

    private const MAX_NAME = 150;
    private const MAX_PLAYER = 20;
    private const MAX_ADDRESS = 500;
    private const MAX_SECONDS = 24 * 3600;

    /**
     * The columns to store, or null when the request does not hold a usable video or recording.
     * The texts are encoded for HTML, as Matomo stores what the tracker receives.
     *
     * @param array<string, mixed> $params
     * @return array<string, int|string>|null
     */
    public static function fromRequestParams(array $params): ?array
    {
        $name = self::text($params[self::PARAMETER] ?? '', self::MAX_NAME);
        $index = $params['rmm_i'] ?? 0;
        if ($name === '' || !is_numeric($index) || $index < 0 || $index >= self::MAX_MEDIA_PER_PAGE) {
            return null;
        }

        $played = (int) (($params['rmm_s'] ?? 0) == 1);
        $idPageView = $params['pv_id'] ?? '';
        $url = $params['url'] ?? '';
        $player = $params['rmm_y'] ?? '';

        return [
            'idpageview' => is_string($idPageView) && preg_match('/^[a-zA-Z0-9]{1,6}$/', $idPageView) ? $idPageView : '',
            'media_index' => (int) $index,
            'media_name' => $name,
            'kind' => ($params['rmm_k'] ?? '') === 'a' ? self::AUDIO : self::VIDEO,
            'player' => is_string($player) && preg_match('/^[a-z0-9]{1,' . self::MAX_PLAYER . '}$/', $player) ? $player : '',
            'length' => self::number($params['rmm_l'] ?? 0, self::MAX_SECONDS),
            'played' => $played,
            'time_to_play' => $played ? self::number($params['rmm_w'] ?? 0, self::MAX_SECONDS) : 0,
            'time_watched' => $played ? self::number($params['rmm_t'] ?? 0, self::MAX_SECONDS) : 0,
            'parts' => $played ? self::number($params['rmm_b'] ?? 0, (1 << LogMedia::PARTS) - 1) : 0,
            // What follows ? and # can hold personal data and is not needed to find the page.
            'page_url' => self::text(is_string($url) ? preg_split('/[?#]/', $url)[0] : '', self::MAX_ADDRESS, self::MAX_ADDRESS),
        ];
    }

    /**
     * @param mixed $value
     */
    private static function text($value, int $max, int $maxEncoded = 150): string
    {
        if (!is_string($value)) {
            return '';
        }
        $text = trim(mb_substr(mb_scrub($value, 'UTF-8'), 0, $max, 'UTF-8'));

        // Encoding makes a text longer than its column.
        return mb_substr(Common::sanitizeInputValue($text), 0, $maxEncoded, 'UTF-8');
    }

    /**
     * @param mixed $value
     */
    private static function number($value, int $max): int
    {
        return is_numeric($value) ? max(0, min($max, (int) $value)) : 0;
    }
}
