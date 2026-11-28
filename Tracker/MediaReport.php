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
    // The parameter that names a play in the media parameters of Matomo's HTTP Tracking API.
    public const MATOMO_PARAMETER = 'ma_id';
    public const VIDEO = 1;
    public const AUDIO = 2;
    // Players can come and go while a page stays open. Each has a number of its own.
    public const MAX_INDEX = 255;

    private const MAX_NAME = 150;
    private const MAX_PLAYER = 20;
    private const MAX_ADDRESS = 500;
    private const MAX_SECONDS = 24 * 3600;
    private const MAX_PIXELS = 20000;
    private const MAX_POSITIONS = 500;
    // A tracker tells the positions that were played in steps of this many seconds.
    private const POSITION_STEP = 5;

    /**
     * The columns to store, or null when the request does not hold a usable video or recording.
     * The texts are encoded for HTML, as Matomo stores what the tracker receives.
     *
     * @param array<string, mixed> $params
     * @return array<string, int|string>|null
     */
    public static function fromRequestParams(array $params): ?array
    {
        if (array_key_exists(self::PARAMETER, $params)) {
            $media = self::fromOwnParams($params);
        } elseif (array_key_exists(self::MATOMO_PARAMETER, $params)) {
            $media = self::fromMatomoParams($params);
        } else {
            return null;
        }
        if ($media === null || $media['media_name'] === '') {
            return null;
        }

        // A play sent with the parameters of Matomo is known by its ID alone: its tracker can give
        // every request a page view ID of its own.
        $idPageView = array_key_exists(self::PARAMETER, $params) ? ($params['pv_id'] ?? '') : '';
        $url = $params['url'] ?? '';

        return [
            'idpageview' => is_string($idPageView) && preg_match('/^[a-zA-Z0-9]{1,6}$/', $idPageView) ? $idPageView : '',
        ] + $media + [
            // What follows ? and # can hold personal data and is not needed to find the page.
            'page_url' => self::text(is_string($url) ? preg_split('/[?#]/', $url)[0] : '', self::MAX_ADDRESS, self::MAX_ADDRESS),
        ];
    }

    /**
     * What the tracker of the plugin sends: rmm_n and the parameters that go with it.
     *
     * @param array<string, mixed> $params
     * @return array<string, int|string>|null
     */
    private static function fromOwnParams(array $params): ?array
    {
        $index = $params['rmm_i'] ?? 0;
        if (!is_numeric($index) || $index < 0 || $index > self::MAX_INDEX) {
            return null;
        }

        $played = (int) (($params['rmm_s'] ?? 0) == 1);

        return [
            'media_key' => (string) (int) $index,
            'media_name' => self::text($params[self::PARAMETER], self::MAX_NAME),
            'kind' => ($params['rmm_k'] ?? '') === 'a' ? self::AUDIO : self::VIDEO,
            'player' => self::player($params['rmm_y'] ?? ''),
            'length' => self::number($params['rmm_l'] ?? 0, self::MAX_SECONDS),
            'played' => $played,
            'time_to_play' => $played ? self::number($params['rmm_w'] ?? 0, self::MAX_SECONDS) : 0,
            'time_watched' => $played ? self::number($params['rmm_t'] ?? 0, self::MAX_SECONDS) : 0,
            'parts' => $played ? self::number($params['rmm_b'] ?? 0, (1 << LogMedia::PARTS) - 1) : 0,
            'width' => self::number($params['rmm_x'] ?? 0, self::MAX_PIXELS),
            'height' => self::number($params['rmm_h'] ?? 0, self::MAX_PIXELS),
            'fullscreen' => (int) ($played && ($params['rmm_f'] ?? 0) == 1),
            'playing' => (int) ($played && ($params['rmm_p'] ?? 0) == 1),
        ];
    }

    /**
     * The media parameters of Matomo's HTTP Tracking API, ma_id and those that go with it, as
     * the trackers for apps and players of other makers send them.
     *
     * @param array<string, mixed> $params
     * @return array<string, int|string>|null
     */
    private static function fromMatomoParams(array $params): ?array
    {
        $id = $params[self::MATOMO_PARAMETER];
        if (!is_scalar($id) || (string) $id === '') {
            return null;
        }
        $id = (string) $id;

        $resource = is_string($params['ma_re'] ?? null) ? $params['ma_re'] : '';
        $file = preg_replace('/\.[a-z0-9]+$/i', '', rawurldecode(basename((string) preg_split('/[?#]/', $resource)[0])));
        $name = self::text($params['ma_ti'] ?? '', self::MAX_NAME);

        $length = self::number($params['ma_le'] ?? 0, self::MAX_SECONDS);
        $watched = self::number($params['ma_st'] ?? 0, self::MAX_SECONDS);
        // The positions that were played, in seconds. A position stands for the seconds before it.
        $positions = is_string($params['ma_se'] ?? null) ? array_slice(array_filter(explode(',', $params['ma_se']), 'is_numeric'), 0, self::MAX_POSITIONS) : [];
        $played = (int) ($watched > 0 || $positions);

        $parts = 0;
        if ($played && $length > 0) {
            foreach ($positions as $position) {
                $parts |= self::parts((float) $position - self::POSITION_STEP, (float) $position, $length);
            }
            if (is_numeric($params['ma_ps'] ?? null)) {
                $parts |= self::parts((float) $params['ma_ps'], (float) $params['ma_ps'], $length);
            }
        }

        return [
            'media_key' => 'ma' . (preg_match('/^[A-Za-z0-9_-]{1,38}$/', $id) ? $id : md5($id)),
            'media_name' => $name !== '' ? $name : self::text($file !== '' ? $file : $resource, self::MAX_NAME),
            'kind' => ($params['ma_mt'] ?? '') === 'audio' ? self::AUDIO : self::VIDEO,
            'player' => self::player($params['ma_pn'] ?? ''),
            'length' => $length,
            'played' => $played,
            'time_to_play' => $played ? self::number($params['ma_ttp'] ?? 0, self::MAX_SECONDS) : 0,
            'time_watched' => $watched,
            'parts' => $parts,
            'width' => self::number($params['ma_w'] ?? 0, self::MAX_PIXELS),
            'height' => self::number($params['ma_h'] ?? 0, self::MAX_PIXELS),
            'fullscreen' => (int) ($played && ($params['ma_fs'] ?? 0) == 1),
            // These parameters do not tell a pause. A player that pauses stops sending.
            'playing' => $played,
        ];
    }

    /**
     * The bits of the parts that the seconds from one position to another are in, or 0 when
     * they are outside the length.
     */
    private static function parts(float $from, float $to, int $length): int
    {
        if ($to > $length || $to < 0) {
            return 0;
        }

        $from = max(0, $from);
        $first = min(LogMedia::PARTS - 1, (int) floor($from / $length * LogMedia::PARTS));
        // The end of what was played is not in the part that begins there.
        $last = min(LogMedia::PARTS - 1, (int) floor(max($from, $to - 0.001) / $length * LogMedia::PARTS));

        return ((1 << ($last + 1)) - 1) & ~((1 << $first) - 1);
    }

    /**
     * @param mixed $value
     */
    private static function player($value): string
    {
        return is_string($value) ? substr((string) preg_replace('/[^a-z0-9]/', '', strtolower($value)), 0, self::MAX_PLAYER) : '';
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
