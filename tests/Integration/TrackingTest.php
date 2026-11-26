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
use Piwik\Db;
use Piwik\NoAccessException;
use Piwik\Plugins\PrivacyManager\Model\DataSubjects;
use Piwik\Plugins\RebelMedia\Actions\ActionMedia;
use Piwik\Plugins\RebelMedia\API as MediaApi;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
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
        // A request that arrives late does not take anything back.
        SiteWithMedia::trackMedia($tracker, 'Intro');

        $media = $this->getLog();
        $this->assertCount(1, $media);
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
                'idpageview' => 'p' . $i, 'media_index' => 0, 'media_name' => 'Intro', 'kind' => 1,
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
        $this->assertSame('video', $permit->getColumn('kind'));
        $this->assertEquals(200, $permit->getColumn('length'));
        $this->assertEquals(3, $permit->getColumn('nb_impressions'));
        $this->assertEquals(2, $permit->getColumn('nb_plays'));
        $this->assertEquals(0.667, $permit->getColumn('play_rate'));
        $this->assertEquals(150, $permit->getColumn('avg_time_watched'));
        $this->assertEquals(0.5, $permit->getColumn('finish_rate'));
        $this->assertEquals(2, $permit->getColumn('nb_part_9'));
        $this->assertEquals(1, $permit->getColumn('nb_part_10'));

        $podcast = $media->getRowFromLabel(SiteWithMedia::PODCAST);
        $this->assertSame('audio', $podcast->getColumn('kind'));
        $this->assertEquals(1, $podcast->getColumn('play_rate'));
        $this->assertEquals(0, $podcast->getColumn('finish_rate'));
        $this->assertEquals(2, $podcast->getColumn('nb_part_1'));
        $this->assertEquals(1, $podcast->getColumn('nb_part_2'));
    }

    public function testVideosAreSummedOverSeveralDays()
    {
        SiteWithMedia::trackMediaOfFiveVisits('2024-03-04');
        SiteWithMedia::trackMediaOfFiveVisits();

        $permit = $this->report('week')->getRowFromLabel(SiteWithMedia::PERMIT);
        $this->assertEquals(6, $permit->getColumn('nb_impressions'));
        $this->assertEquals(4, $permit->getColumn('nb_plays'));
        $this->assertEquals(150, $permit->getColumn('avg_time_watched'));
        $this->assertEquals(2, $permit->getColumn('nb_part_19'));
        // The length and the kind are not sums.
        $this->assertEquals(200, $permit->getColumn('length'));
        $this->assertSame('video', $permit->getColumn('kind'));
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
        $this->assertEquals(1, $media->getRowFromLabel('Intro')->getColumn('nb_impressions'));
        $this->assertEquals(2, $this->report()->getRowFromLabel('Intro')->getColumn('nb_impressions'));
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
        $this->assertSame([3, 1], $pages->getColumn('nb_impressions'));
        $this->assertSame([2, 1], $pages->getColumn('nb_plays'));
    }

    public function testAVideoCanBeFollowedOverTime()
    {
        SiteWithMedia::trackMediaOfFiveVisits('2024-03-04');
        SiteWithMedia::trackMedia(SiteWithMedia::startVisit(1), SiteWithMedia::PERMIT, ['rmm_s' => 1]);

        $days = Request::processRequest('RebelMedia.getMedia', ['idSite' => 1, 'period' => 'day', 'date' => '2024-03-03,' . self::DAY, 'label' => SiteWithMedia::PERMIT]);

        $plays = [];
        foreach ($days->getDataTables() as $day => $table) {
            $plays[$day] = $table->getRowsCount() ? $table->getFirstRow()->getColumn('nb_plays') : 0;
        }
        $this->assertEquals(['2024-03-03' => 0, '2024-03-04' => 2, '2024-03-05' => 1], $plays);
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

    /**
     * The report as the API gives it, with the rates that are worked out.
     */
    private function report(string $period = 'day'): DataTable
    {
        return Request::processRequest('RebelMedia.getMedia', ['idSite' => 1, 'period' => $period, 'date' => self::DAY]);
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
