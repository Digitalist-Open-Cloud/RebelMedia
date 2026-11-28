<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\tests\Fixtures;

use Piwik\Tests\Framework\Fixture;

/**
 * A website with a video and a recording, and five visits on one day.
 * - "How to apply for a building permit", a video of 200 seconds: one visitor plays all of it,
 *   one plays the first half, one only sees it.
 * - "The podcast", a recording of 600 seconds: one visitor plays the first half, one the first
 *   tenth.
 *
 * A second website has a visit and no media.
 */
class SiteWithMedia extends Fixture
{
    public const DAY = '2024-03-05';
    public const PERMIT = 'How to apply for a building permit';
    public const PODCAST = 'The podcast';
    public const BROADCAST = 'Council meeting';
    public const DAY_BEFORE = '2024-03-04';

    private const ALL = 0xFFFFF;
    private const HALF = 0x3FF;
    private const TENTH = 0b11;

    /**
     * @var int
     */
    private static $visits = 0;

    public function setUp(): void
    {
        if (!self::siteCreated(1)) {
            self::createWebsite('2023-01-01 00:00:00', 0, 'Media', 'http://example.org');
            self::createWebsite('2023-01-01 00:00:00', 0, 'No media', 'http://example.org');
        }
        self::trackMediaOfFiveVisits();
        self::trackBroadcast(self::DAY_BEFORE);
        self::startVisit(2);
    }

    public function tearDown(): void
    {
    }

    /**
     * A broadcast three visitors played: two from 10:01 to 10:25 and one from 10:11 to 10:21.
     */
    public static function trackBroadcast(string $day): void
    {
        foreach ([['10:01:00', '10:25:00'], ['10:01:30', '10:25:10'], ['10:11:00', '10:21:00']] as [$from, $to]) {
            $tracker = self::startVisit(1, $day);
            $tracker->setForceVisitDateTime($day . ' ' . $from);
            self::trackMedia($tracker, self::BROADCAST, ['rmm_s' => 1, 'rmm_p' => 1]);
            $tracker->setForceVisitDateTime($day . ' ' . $to);
            self::trackMedia($tracker, self::BROADCAST, ['rmm_s' => 1, 'rmm_t' => 600]);
        }
    }

    public static function trackMediaOfFiveVisits(string $day = self::DAY): void
    {
        $permit = ['rmm_l' => 200];
        $podcast = ['rmm_k' => 'a', 'rmm_l' => 600];
        self::trackMedia(self::startVisit(1, $day), self::PERMIT, $permit + ['rmm_s' => 1, 'rmm_w' => 8, 'rmm_t' => 200, 'rmm_b' => self::ALL, 'rmm_x' => 1920, 'rmm_h' => 1080, 'rmm_f' => 1]);
        self::trackMedia(self::startVisit(1, $day), self::PERMIT, $permit + ['rmm_s' => 1, 'rmm_w' => 4, 'rmm_t' => 100, 'rmm_b' => self::HALF, 'rmm_x' => 1280, 'rmm_h' => 720]);
        self::trackMedia(self::startVisit(1, $day), self::PERMIT, $permit);
        self::trackMedia(self::startVisit(1, $day), self::PODCAST, $podcast + ['rmm_s' => 1, 'rmm_t' => 300, 'rmm_b' => self::HALF]);
        self::trackMedia(self::startVisit(1, $day), self::PODCAST, $podcast + ['rmm_s' => 1, 'rmm_t' => 60, 'rmm_b' => self::TENTH]);
    }

    /**
     * A new visitor with one page view, a minute before what is tracked next.
     */
    public static function startVisit(int $idSite, string $day = self::DAY, string $userAgent = ''): \MatomoTracker
    {
        $tracker = self::getTracker($idSite, $day . ' 10:00:00', true, true);
        $tracker->setTokenAuth(self::getTokenAuth());
        $tracker->setNewVisitorId();
        // Matomo takes requests from one address for one visit.
        $tracker->setIp('10.0.0.' . (1 + self::$visits++));
        if ($userAgent !== '') {
            $tracker->setUserAgent($userAgent);
        }
        $tracker->setUrl('http://example.org/watch?token=secret');
        $tracker->setPageviewId('first');
        self::checkResponse($tracker->doTrackPageView('Watch'));
        $tracker->setForceVisitDateTime($day . ' 10:01:00');

        return $tracker;
    }

    /**
     * What the tracker of the browser sends about a video or recording. Without more, it was seen
     * and not played.
     *
     * @param array<string, int|string> $params
     */
    public static function trackMedia(\MatomoTracker $tracker, string $name, array $params = []): void
    {
        $params += ['ca' => 1, 'rmm_n' => $name, 'rmm_i' => 0, 'rmm_k' => 'v', 'rmm_y' => 'html5', 'rmm_l' => 0, 'rmm_s' => 0, 'rmm_w' => 0, 'rmm_t' => 0, 'rmm_b' => 0];
        foreach ($params as $key => $value) {
            $tracker->setCustomTrackingParameter($key, $value);
        }
        self::checkResponse($tracker->doTrackPageView('Watch'));
    }
}
