<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\tests\Integration;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\Container\StaticContainer;
use Piwik\DataTable;
use Piwik\Date;
use Piwik\Db;
use Piwik\NoAccessException;
use Piwik\Plugins\Live\API as LiveApi;
use Piwik\Plugins\PrivacyManager\Model\DataSubjects;
use Piwik\Plugins\RebelMedia\Actions\ActionMedia;
use Piwik\Plugins\RebelMedia\API as MediaApi;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
use Piwik\Plugins\RebelMedia\RebelMedia;
use Piwik\Plugins\RebelMedia\tests\Fixtures\SiteWithMedia;
use Piwik\Plugins\VisitsSummary\API as VisitsSummaryApi;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group RebelMedia
 * @group Plugins
 */
class TrackingTest extends IntegrationTestCase
{
    private const DAY = SiteWithMedia::DAY;

    public function setUp(): void
    {
        parent::setUp();
        FakeAccess::clearAccess(true);
        Fixture::loadAllTranslations();
        Fixture::createSuperUser();
        Fixture::createWebsite('2024-01-01 00:00:00');
        Fixture::createWebsite('2024-01-01 00:00:00');
    }

    public function testAVideoIsStoredWithTheVisitItWasSeenIn()
    {
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro', ['rmm_l' => 90]);

        $media = $this->getLog();
        $this->assertCount(1, $media);
        $this->assertSame('Intro', $media[0]['media_name']);
        $this->assertEquals(0, $media[0]['played']);
        $this->assertEquals(90, $media[0]['length']);
        $this->assertEquals(1, $media[0]['idsite']);
        $this->assertSame(self::DAY . ' 10:01:00', $media[0]['server_time']);
        $this->assertSame('http://example.org/watch', $media[0]['page_url']);
        $this->assertEquals(Db::fetchOne('SELECT idvisit FROM ' . Common::prefixTable('log_visit')), $media[0]['idvisit']);
    }

    public function testAVideoIsNotCountedAsAPageView()
    {
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro');

        $summary = VisitsSummaryApi::getInstance()->get(1, 'day', self::DAY)->getFirstRow();
        $this->assertEquals(1, $summary->getColumn('nb_visits'));
        $this->assertEquals(1, $summary->getColumn('nb_actions'));
    }

    public function testWhatIsSentLaterInAPageViewAddsToItsVideo()
    {
        $tracker = SiteWithMedia::startVisit(1);
        SiteWithMedia::trackMedia($tracker, 'Intro');
        SiteWithMedia::trackMedia($tracker, 'Intro', ['rmm_l' => 90, 'rmm_s' => 1, 'rmm_w' => 4, 'rmm_t' => 10, 'rmm_b' => 0b11]);
        SiteWithMedia::trackMedia($tracker, 'Intro', ['rmm_l' => 90, 'rmm_s' => 1, 'rmm_w' => 4, 'rmm_t' => 30, 'rmm_b' => 0b1100]);
        // A request that arrives late does not take anything back. A player in a frame tells its name late.
        SiteWithMedia::trackMedia($tracker, 'Introduction');

        $media = $this->getLog();
        $this->assertCount(1, $media);
        $this->assertSame('Introduction', $media[0]['media_name']);
        $this->assertEquals(1, $media[0]['played']);
        $this->assertEquals(90, $media[0]['length']);
        $this->assertEquals(4, $media[0]['time_to_play']);
        $this->assertEquals(30, $media[0]['time_watched']);
        $this->assertEquals(0b1111, $media[0]['parts']);
    }

    public function testAVideoCountsAgainInAnotherPageViewAndNextToAnotherVideo()
    {
        $tracker = SiteWithMedia::startVisit(1);
        SiteWithMedia::trackMedia($tracker, 'Intro');
        SiteWithMedia::trackMedia($tracker, 'Outro', ['rmm_i' => 1]);
        $tracker->setPageviewId('second');
        SiteWithMedia::trackMedia($tracker, 'Intro');

        $this->assertSame(['Intro', 'Outro', 'Intro'], array_column($this->getLog(), 'media_name'));
    }

    public function testAVisitStoresNoMoreVideosThanTheLimit()
    {
        $tracker = SiteWithMedia::startVisit(1);
        SiteWithMedia::trackMedia($tracker, 'Intro');
        $idVisit = $this->getLog()[0]['idvisit'];
        for ($i = 1; $i <= ActionMedia::MAX_MEDIA_PER_VISIT; $i++) {
            (new LogMedia())->record([
                'idsite' => 1, 'idvisit' => $idVisit, 'idvisitor' => 'visitor1', 'server_time' => self::DAY . ' 10:01:00',
                'idpageview' => 'p' . $i, 'media_key' => '0', 'media_name' => 'Intro', 'kind' => 1,
            ]);
        }

        $tracker->setPageviewId('second');
        SiteWithMedia::trackMedia($tracker, 'One too many');

        $this->assertNotContains('One too many', array_column($this->getLog(), 'media_name'));
    }

    public function testVideosAndRecordingsAreReportedWithTheirRates()
    {
        SiteWithMedia::trackMediaOfFiveVisits();

        $media = $this->report();
        $this->assertSame([SiteWithMedia::PERMIT, SiteWithMedia::PODCAST], $media->getColumn('label'));

        $permit = $media->getRowFromLabel(SiteWithMedia::PERMIT);
        $this->assertSame('video', $permit->getColumn('media_kind'));
        $this->assertEquals(200, $permit->getColumn('media_length'));
        $this->assertEquals(3, $permit->getColumn('nb_media_impressions'));
        $this->assertEquals(2, $permit->getColumn('nb_media_plays'));
        $this->assertEquals(0.6667, $permit->getColumn('media_play_rate'));
        $this->assertEquals(150, $permit->getColumn('avg_media_time_watched'));
        $this->assertEquals(0.5, $permit->getColumn('media_finish_rate'));
        $this->assertEquals(2, $permit->getColumn('nb_media_part_9'));
        $this->assertEquals(1, $permit->getColumn('nb_media_part_10'));

        $podcast = $media->getRowFromLabel(SiteWithMedia::PODCAST);
        $this->assertSame('audio', $podcast->getColumn('media_kind'));
        $this->assertEquals(1, $podcast->getColumn('media_play_rate'));
        $this->assertEquals(0, $podcast->getColumn('media_finish_rate'));
        $this->assertEquals(2, $podcast->getColumn('nb_media_part_1'));
        $this->assertEquals(1, $podcast->getColumn('nb_media_part_2'));
    }

    public function testVideosAreSummedOverSeveralDays()
    {
        SiteWithMedia::trackMediaOfFiveVisits('2024-03-04');
        SiteWithMedia::trackMediaOfFiveVisits();

        $permit = $this->report('week')->getRowFromLabel(SiteWithMedia::PERMIT);
        $this->assertEquals(6, $permit->getColumn('nb_media_impressions'));
        $this->assertEquals(4, $permit->getColumn('nb_media_plays'));
        $this->assertEquals(150, $permit->getColumn('avg_media_time_watched'));
        $this->assertEquals(2, $permit->getColumn('nb_media_part_19'));
        // The length and the kind are not sums.
        $this->assertEquals(200, $permit->getColumn('media_length'));
        $this->assertSame('video', $permit->getColumn('media_kind'));
    }

    public function testTheVideosOfASegmentOfVisitsAreReported()
    {
        $tracker = SiteWithMedia::startVisit(1);
        $tracker->setUserId('alice');
        SiteWithMedia::trackMedia($tracker, 'Intro', ['rmm_s' => 1]);
        // Two videos in one visit are still two videos.
        SiteWithMedia::trackMedia($tracker, 'Outro', ['rmm_i' => 1]);
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro');

        $media = MediaApi::getInstance()->getMedia(1, 'day', self::DAY, 'userId==alice');
        $this->assertEqualsCanonicalizing(['Intro', 'Outro'], $media->getColumn('label'));
        $this->assertEquals(1, $media->getRowFromLabel('Intro')->getColumn('nb_media_impressions'));
        $this->assertEquals(2, $this->report()->getRowFromLabel('Intro')->getColumn('nb_media_impressions'));
    }

    public function testAPlayerOfAnotherMakerCanSendTheMediaParametersOfMatomo()
    {
        $tracker = SiteWithMedia::startVisit(1);
        $media = ['ma_id' => '8C1gOQ', 'ma_ti' => 'Episode 14', 'ma_re' => 'https://example.org/episode-14.mp3', 'ma_mt' => 'audio', 'ma_pn' => 'app', 'ma_le' => 600];
        $this->trackWith($tracker, $media + ['ma_st' => 0]);
        $this->trackWith($tracker, $media + ['ma_st' => 10, 'ma_ttp' => 4, 'ma_ps' => 10, 'ma_se' => '5,10']);
        $this->trackWith($tracker, $media + ['ma_st' => 300, 'ma_ttp' => 4, 'ma_ps' => 300, 'ma_se' => '30,60,300']);
        // Another play has another ID.
        $this->trackWith($tracker, ['ma_id' => 'Zq91xa', 'ma_st' => 0] + $media);

        $log = $this->getLog();
        $this->assertSame(['Episode 14', 'Episode 14'], array_column($log, 'media_name'));
        $this->assertEquals([1, 4, 300, 600, 2, 'app'], [$log[0]['played'], $log[0]['time_to_play'], $log[0]['time_watched'], $log[0]['length'], $log[0]['kind'], $log[0]['player']]);
        // Half of the recording is its first ten parts, and the position at 300 seconds is in the eleventh.
        $this->assertEquals(0b10000000011, $log[0]['parts'] & 0b10000000011);
        $this->assertEquals(0, $log[1]['played']);

        $episode = $this->report()->getRowFromLabel('Episode 14');
        $this->assertEquals([2, 1, 300], [$episode->getColumn('nb_media_impressions'), $episode->getColumn('nb_media_plays'), $episode->getColumn('avg_media_time_watched')]);
        // They are not page views.
        $this->assertEquals(1, VisitsSummaryApi::getInstance()->get(1, 'day', self::DAY)->getFirstRow()->getColumn('nb_actions'));
    }

    public function testAVisitCanBeginWithAVideo()
    {
        $tracker = Fixture::getTracker(1, self::DAY . ' 10:00:00', true, true);
        $tracker->setTokenAuth(Fixture::getTokenAuth());
        $media = ['ma_id' => 'app1', 'ma_ti' => 'In the app', 'ma_mt' => 'video', 'ma_le' => 40];
        $this->trackWith($tracker, $media + ['ma_st' => 0]);
        $this->trackWith($tracker, $media + ['ma_st' => 20, 'ma_se' => '5,10,15,20']);

        $log = $this->getLog();
        $this->assertCount(1, $log);
        $this->assertEquals([1, 20, 0b1111111111], [$log[0]['played'], $log[0]['time_watched'], $log[0]['parts']]);
        $this->assertEquals(1, VisitsSummaryApi::getInstance()->get(1, 'day', self::DAY)->getFirstRow()->getColumn('nb_visits'));
    }

    public function testAVideoIsReportedWithThePagesItIsOn()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        $tracker = SiteWithMedia::startVisit(1);
        $tracker->setUrl('http://example.org/start');
        SiteWithMedia::trackMedia($tracker, SiteWithMedia::PERMIT, ['rmm_s' => 1]);

        $permit = $this->report()->getRowFromLabel(SiteWithMedia::PERMIT);
        $pages = MediaApi::getInstance()->getPages(1, 'day', self::DAY, $permit->getIdSubDataTable());

        $this->assertSame(['http://example.org/watch', 'http://example.org/start'], $pages->getColumn('label'));
        $this->assertSame([3, 1], $pages->getColumn('nb_media_impressions'));
        $this->assertSame([2, 1], $pages->getColumn('nb_media_plays'));
    }

    public function testAVideoCanBeFollowedOverTime()
    {
        SiteWithMedia::trackMediaOfFiveVisits('2024-03-04');
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), SiteWithMedia::PERMIT, ['rmm_s' => 1]);

        $days = Request::processRequest('RebelMedia.getMedia', ['idSite' => 1, 'period' => 'day', 'date' => '2024-03-03,' . self::DAY, 'label' => SiteWithMedia::PERMIT]);

        $plays = [];
        foreach ($days->getDataTables() as $day => $table) {
            $plays[$day] = $table->getRowsCount() ? $table->getFirstRow()->getColumn('nb_media_plays') : 0;
        }
        $this->assertEquals(['2024-03-03' => 0, '2024-03-04' => 2, '2024-03-05' => 1], $plays);
    }

    public function testAVideoIsReportedWithTheSizesOfItsPictureAndItsPlaysInFullScreen()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        $tracker = SiteWithMedia::startVisit(1);
        // The quality changes while it plays, and full screen is left again.
        $media = ['ma_id' => 'p1', 'ma_ti' => SiteWithMedia::PERMIT, 'ma_mt' => 'video', 'ma_le' => 200];
        $this->trackWith($tracker, $media + ['ma_st' => 5, 'ma_w' => 640, 'ma_h' => 360, 'ma_fs' => 1]);
        $this->trackWith($tracker, $media + ['ma_st' => 20, 'ma_w' => 1280, 'ma_h' => 720, 'ma_fs' => 0]);
        $this->trackWith($tracker, $media + ['ma_st' => 30]);

        $sizes = MediaApi::getInstance()->getSizes(1, 'day', self::DAY, SiteWithMedia::PERMIT);

        $this->assertSame(['1280x720', '1920x1080'], $sizes->getColumn('label'));
        $this->assertSame([2, 1], $sizes->getColumn('nb_media_plays'));
        $this->assertEquals(2, $this->report()->getRowFromLabel(SiteWithMedia::PERMIT)->getColumn('nb_media_fullscreen'));
        $this->assertSame(0, MediaApi::getInstance()->getSizes(1, 'day', self::DAY, SiteWithMedia::PODCAST)->getRowsCount());
    }

    public function testTheSizesOfThePictureNeedViewAccessToTheirWebsite()
    {
        FakeAccess::$superUser = false;
        FakeAccess::$idSitesView = [1];
        $this->expectException(NoAccessException::class);

        MediaApi::getInstance()->getSizes(2, 'day', self::DAY, 'Intro');
    }

    public function testAPlayThatTurnsOutToBeABroadcastLosesItsLengthAndParts()
    {
        $tracker = SiteWithMedia::startVisit(1);
        SiteWithMedia::trackMedia($tracker, 'P1', ['rmm_l' => 10880]);
        SiteWithMedia::trackMedia($tracker, 'P1', ['rmm_l' => 10880, 'rmm_s' => 1, 'rmm_b' => 1 << 19]);
        SiteWithMedia::trackMedia($tracker, 'P1', ['rmm_l' => 0, 'rmm_s' => 1, 'rmm_t' => 15]);

        $log = $this->getLog();
        $this->assertEquals([0, 0, 15], [$log[0]['length'], $log[0]['parts'], $log[0]['time_watched']]);
    }

    public function testWhatIsPlayedRightNowIsToldWithThePlaysOfTheLastMinutes()
    {
        // Plays now, since four minutes.
        $now = SiteWithMedia::startVisit(1);
        $now->setForceVisitDateTime(self::DAY . ' 10:26:00');
        SiteWithMedia::trackMedia($now, 'Council meeting', ['rmm_s' => 1, 'rmm_p' => 1]);
        $now->setForceVisitDateTime(self::DAY . ' 10:29:50');
        SiteWithMedia::trackMedia($now, 'Council meeting', ['rmm_s' => 1, 'rmm_p' => 1, 'rmm_t' => 230]);
        // Played for two minutes and paused ten minutes ago.
        $paused = SiteWithMedia::startVisit(1);
        $paused->setForceVisitDateTime(self::DAY . ' 10:18:00');
        SiteWithMedia::trackMedia($paused, 'Intro', ['rmm_l' => 300, 'rmm_s' => 1, 'rmm_p' => 1]);
        $paused->setForceVisitDateTime(self::DAY . ' 10:20:00');
        SiteWithMedia::trackMedia($paused, 'Intro', ['rmm_l' => 300, 'rmm_s' => 1, 'rmm_t' => 120]);
        // Said it played two minutes ago and nothing since.
        $gone = SiteWithMedia::startVisit(1);
        $gone->setForceVisitDateTime(self::DAY . ' 10:28:00');
        SiteWithMedia::trackMedia($gone, 'Intro', ['rmm_l' => 300, 'rmm_s' => 1, 'rmm_p' => 1]);
        // Seen and not played, and a play on another website.
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Outro');
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(2), 'Elsewhere', ['rmm_s' => 1, 'rmm_p' => 1]);

        Date::$now = strtotime(self::DAY . ' 10:30:00 UTC');
        $live = MediaApi::getInstance()->getLive(1);

        $this->assertSame([1, 3], [$live['playing'], $live['started']]);
        $this->assertSame([
            ['label' => 'Council meeting', 'kind' => 'video', 'length' => 0, 'playing' => 1, 'started' => 1],
            ['label' => 'Intro', 'kind' => 'video', 'length' => 300, 'playing' => 0, 'started' => 2],
        ], $live['media']);
        $this->assertCount(30, $live['minutes']);
        // From 10:18 to 10:20 one played, in 10:26 and 10:27 one, in 10:28 two and in the last minute one.
        $this->assertSame([1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 2, 1], array_slice($live['minutes'], 18));
        $this->assertSame(0, array_sum(array_slice($live['minutes'], 0, 18)));
    }

    public function testWhatIsPlayedRightNowNeedsViewAccessToItsWebsite()
    {
        FakeAccess::$superUser = false;
        FakeAccess::$idSitesView = [1];
        $this->expectException(NoAccessException::class);

        MediaApi::getInstance()->getLive(2);
    }

    public function testABroadcastIsReportedWithItsViewersByTheClock()
    {
        foreach ([['10:01:00', '10:03:30'], ['10:02:10', '10:02:50'], ['10:05:00', '10:05:20']] as [$from, $to]) {
            $tracker = SiteWithMedia::startVisit(1);
            $tracker->setForceVisitDateTime(self::DAY . ' ' . $from);
            SiteWithMedia::trackMedia($tracker, 'Council meeting', ['rmm_s' => 1, 'rmm_p' => 1]);
            $tracker->setForceVisitDateTime(self::DAY . ' ' . $to);
            SiteWithMedia::trackMedia($tracker, 'Council meeting', ['rmm_s' => 1, 'rmm_t' => 20]);
        }
        // A video with a length has its parts and no clock.
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro', ['rmm_l' => 90, 'rmm_s' => 1]);

        $viewers = MediaApi::getInstance()->getViewers(1, 'day', self::DAY, 'Council meeting');

        $this->assertSame([self::DAY . ' 10:01', self::DAY . ' 10:02', self::DAY . ' 10:03', self::DAY . ' 10:05'], $viewers->getColumn('label'));
        $this->assertSame([1, 2, 1, 1], $viewers->getColumn('nb_media_viewers'));
        $this->assertSame(4, MediaApi::getInstance()->getViewers(1, 'week', self::DAY, 'Council meeting')->getRowsCount());
        $this->assertSame(0, MediaApi::getInstance()->getViewers(1, 'day', self::DAY, 'Intro')->getRowsCount());
    }

    public function testTheViewersOfABroadcastNeedViewAccessToItsWebsite()
    {
        FakeAccess::$superUser = false;
        FakeAccess::$idSitesView = [1];
        $this->expectException(NoAccessException::class);

        MediaApi::getInstance()->getViewers(2, 'day', self::DAY, 'Intro');
    }

    public function testAVideoIsReportedWithTheKindsOfDeviceItWasSeenOn()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        $phone = SiteWithMedia::startVisit(1, self::DAY, 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
        SiteWithMedia::trackMedia($phone, SiteWithMedia::PERMIT, ['rmm_s' => 1]);

        $devices = MediaApi::getInstance()->getDevices(1, 'day', self::DAY, SiteWithMedia::PERMIT);

        $this->assertSame(['Desktop', 'Smartphone'], $devices->getColumn('label'));
        $this->assertSame([3, 1], $devices->getColumn('nb_media_impressions'));
        $this->assertSame([2, 1], $devices->getColumn('nb_media_plays'));
        $this->assertSame([2], MediaApi::getInstance()->getDevices(1, 'day', self::DAY, SiteWithMedia::PODCAST)->getColumn('nb_media_impressions'));
    }

    public function testTheKindsOfDeviceOfAVideoWithSignsInItsNameAreFound()
    {
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Q&A: "what > where"');

        $this->assertSame([1], MediaApi::getInstance()->getDevices(1, 'day', self::DAY, 'Q&A: "what > where"')->getColumn('nb_media_impressions'));
        $this->assertSame([1], Request::processRequest('RebelMedia.getDevices', ['idSite' => 1, 'period' => 'day', 'date' => self::DAY, 'name' => 'Q&A: "what > where"'])->getColumn('nb_media_impressions'));
    }

    public function testHowLongVisitorsWaitBeforeTheyPlayIsReported()
    {
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro', ['rmm_s' => 1, 'rmm_w' => 4]);
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro', ['rmm_s' => 1, 'rmm_w' => 10]);
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro');

        $this->assertEquals(7, $this->report()->getRowFromLabel('Intro')->getColumn('avg_media_time_to_play'));
    }

    public function testOtherReportsCanBeNarrowedToVisitsThatSawOrPlayedAVideo()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        SiteWithMedia::startVisit(1);

        $visits = function (string $segment) {
            return VisitsSummaryApi::getInstance()->get(1, 'day', self::DAY, $segment)->getFirstRow()->getColumn('nb_visits');
        };

        $this->assertEquals(6, $visits(''));
        $this->assertEquals(3, $visits('mediaName==' . urlencode(SiteWithMedia::PERMIT)));
        $this->assertEquals(4, $visits('mediaPlayed==1'));
        $this->assertEquals(1, $visits('mediaPlayed==0'));
    }

    public function testOtherReportsCanBeNarrowedToVisitsThatPlayedOneVideo()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        // A visit that saw the video and played the recording did not play the video.
        $tracker = SiteWithMedia::startVisit(1);
        SiteWithMedia::trackMedia($tracker, SiteWithMedia::PERMIT);
        SiteWithMedia::trackMedia($tracker, SiteWithMedia::PODCAST, ['rmm_i' => 1, 'rmm_s' => 1]);

        $summary = VisitsSummaryApi::getInstance()->get(1, 'day', self::DAY, 'mediaName==' . urlencode(SiteWithMedia::PERMIT) . ';mediaPlayed==1');

        $this->assertEquals(2, $summary->getFirstRow()->getColumn('nb_visits'));
    }

    public function testTheVideosOfAWebsiteAreSuggestedForTheSegment()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(2), 'Other website');
        // The videos of the last days are suggested.
        Date::$now = strtotime(self::DAY . ' 12:00:00 UTC');

        $suggested = Request::processRequest('API.getSuggestedValuesForSegment', ['idSite' => 1, 'segmentName' => 'mediaName']);

        $this->assertSame([SiteWithMedia::PERMIT, SiteWithMedia::PODCAST], $suggested);
    }

    public function testTheVisitLogShowsTheVideosAVisitorPlayed()
    {
        SiteWithMedia::trackMediaOfFiveVisits();
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Live', ['rmm_s' => 1, 'rmm_t' => 3725]);

        $visits = LiveApi::getInstance()->getLastVisitsDetails(1, 'day', self::DAY);
        $visits->applyQueuedFilters();
        $played = [];
        foreach ($visits->getRows() as $visit) {
            foreach ($visit->getColumn('actionDetails') as $action) {
                if ($action['type'] === 'rebelMedia') {
                    $played[] = $action['title'] . ' ' . $action['mediaName'] . ': ' . $action['mediaPlayed'];
                }
            }
        }

        $this->assertEqualsCanonicalizing([
            'Video ' . SiteWithMedia::PERMIT . ': played 3:20 of 3:20',
            'Video ' . SiteWithMedia::PERMIT . ': played 1:40 of 3:20',
            'Audio ' . SiteWithMedia::PODCAST . ': played 5:00 of 10:00',
            'Audio ' . SiteWithMedia::PODCAST . ': played 1:00 of 10:00',
            'Video Live: played 1:02:05',
        ], $played);
    }

    public function testTheTableIsAReportOfMatomoWithItsRatesAsTexts()
    {
        SiteWithMedia::trackMediaOfFiveVisits();

        $report = Request::processRequest('API.getProcessedReport', [
            'idSite' => 1, 'period' => 'day', 'date' => self::DAY, 'apiModule' => 'RebelMedia', 'apiAction' => 'getMedia',
        ]);

        $this->assertSame('Videos and recordings', $report['metadata']['name']);
        $this->assertSame(
            ['nb_media_impressions' => 'Seen', 'nb_media_plays' => 'Plays', 'media_play_rate' => 'Played',
                'avg_media_time_watched' => 'Time played, average', 'avg_media_time_to_play' => 'Time before play, average', 'media_finish_rate' => 'There at the end'],
            array_intersect_key($report['columns'], RebelMedia::METRICS)
        );
        $permit = $report['reportData']->getRowFromLabel(SiteWithMedia::PERMIT);
        $this->assertSame('66.67%', $permit->getColumn('media_play_rate'));
        $this->assertSame('00:02:30', $permit->getColumn('avg_media_time_watched'));
        $this->assertSame('00:00:06', $permit->getColumn('avg_media_time_to_play'));
        $this->assertSame('50%', $permit->getColumn('media_finish_rate'));
    }

    public function testARowOfTheTableCanBeFollowedOverTime()
    {
        SiteWithMedia::trackMediaOfFiveVisits('2024-03-04');
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), SiteWithMedia::PERMIT, ['rmm_s' => 1]);

        $evolution = Request::processRequest('API.getRowEvolution', [
            'idSite' => 1, 'period' => 'day', 'date' => '2024-03-04,' . self::DAY, 'apiModule' => 'RebelMedia', 'apiAction' => 'getMedia',
            'label' => urlencode(SiteWithMedia::PERMIT), 'format_metrics' => 0,
        ]);

        $this->assertEquals(2, $evolution['reportData']->getTable('2024-03-04')->getFirstRow()->getColumn('nb_media_plays'));
        $this->assertEquals(1, $evolution['reportData']->getTable(self::DAY)->getFirstRow()->getColumn('nb_media_plays'));
    }

    public function testTheRowOfTotalsAddsUpTheCountsAndNotTheKindOrTheLength()
    {
        SiteWithMedia::trackMediaOfFiveVisits();

        $totals = Request::processRequest('RebelMedia.getMedia', [
            'idSite' => 1, 'period' => 'day', 'date' => self::DAY, 'keep_totals_row' => 1, 'format_metrics' => 0,
        ])->getTotalsRow();

        $this->assertEquals(5, $totals->getColumn('nb_media_impressions'));
        $this->assertEquals(4, $totals->getColumn('nb_media_plays'));
        $this->assertEquals(0.8, $totals->getColumn('media_play_rate'));
        $this->assertEmpty($totals->getColumn('media_kind'));
        $this->assertEmpty($totals->getColumn('media_length'));
    }

    public function testVideosAreDeletedWithTheirVisit()
    {
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro');
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), 'Intro');
        $idVisit = $this->getLog()[0]['idvisit'];

        StaticContainer::get(DataSubjects::class)->deleteDataSubjects([['idsite' => 1, 'idvisit' => $idVisit]]);

        $media = $this->getLog();
        $this->assertCount(1, $media);
        $this->assertNotEquals($idVisit, $media[0]['idvisit']);
    }

    public function testTheReportNeedsViewAccessToItsWebsite()
    {
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(2), 'Intro');
        FakeAccess::clearAccess(false, [], [1]);

        $this->assertNotNull(MediaApi::getInstance()->getMedia(1, 'day', self::DAY));

        $this->expectException(NoAccessException::class);
        MediaApi::getInstance()->getMedia(2, 'day', self::DAY);
    }

    public function testThePagesNeedViewAccessToTheirWebsite()
    {
        FakeAccess::clearAccess(false, [], [1]);

        $this->expectException(NoAccessException::class);
        MediaApi::getInstance()->getPages(2, 'day', self::DAY, 1);
    }

    public function testTheKindsOfDeviceNeedViewAccessToTheirWebsite()
    {
        FakeAccess::clearAccess(false, [], [1]);

        $this->expectException(NoAccessException::class);
        MediaApi::getInstance()->getDevices(2, 'day', self::DAY, 'Intro');
    }

    public function tearDown(): void
    {
        Date::$now = null;
        parent::tearDown();
    }

    /**
     * @param array<string, int|string> $params
     */
    private function trackWith(\MatomoTracker $tracker, array $params): void
    {
        $tracker->clearCustomTrackingParameters();
        foreach ($params as $key => $value) {
            $tracker->setCustomTrackingParameter($key, $value);
        }
        Fixture::checkResponse($tracker->doTrackPageView('Watch'));
    }

    /**
     * The report as the API gives it, with the rates that are worked out.
     */
    private function report(string $period = 'day'): DataTable
    {
        return Request::processRequest('RebelMedia.getMedia', ['idSite' => 1, 'period' => $period, 'date' => self::DAY, 'format_metrics' => 0]);
    }

    private function getLog(): array
    {
        return Db::fetchAll('SELECT * FROM ' . Common::prefixTable(LogMedia::TABLE) . ' ORDER BY idlog');
    }

    public function provideContainerConfig()
    {
        return ['Piwik\Access' => new FakeAccess()];
    }

    protected static function configureFixture($fixture)
    {
        parent::configureFixture($fixture);
        $fixture->createSuperUser = true;
    }
}
