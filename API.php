<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia;

use Piwik\Archive;
use Piwik\Common;
use Piwik\DataTable;
use Piwik\Date;
use Piwik\Piwik;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
use Piwik\Plugins\RebelMedia\RecordBuilders\Media;
use Piwik\Plugins\RebelMedia\RecordBuilders\Viewers;
use Piwik\Site;
use Piwik\Plugins\RebelMedia\Tracker\MediaReport;

/**
 * The videos and recordings visitors had on the pages of a website.
 *
 * @method static API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    // A player that plays tells so every 15 seconds.
    private const SECONDS_STILL_PLAYING = 45;
    private const MAX_LIVE_MINUTES = 120;
    private const MAX_LIVE_PLAYS = 20000;

    /**
     * A row for each video or recording, the most seen first: media_kind (video or audio),
     * media_length in seconds, nb_media_impressions for the page views it was seen in,
     * nb_media_plays, nb_media_fullscreen for the plays that were in full screen, and
     * nb_media_part_0 to nb_media_part_19 for the plays that had each twentieth of it. Its subtable is getPages.
     *
     * Asked for through the API it also has media_play_rate, avg_media_time_watched and
     * avg_media_time_to_play in seconds, and media_finish_rate for the plays that had its last
     * part. They are numbers with format_metrics=0 and texts otherwise.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getMedia($idSite, $period, $date, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $table = Archive::createDataTableFromArchive(Media::RECORD, $idSite, $period, $date, $segment);
        $table->filter('Sort', ['nb_media_impressions', 'desc']);
        // For the row of totals: the kind and the length of the rows can not be added up.
        $table->filter(function (DataTable $table) {
            $table->setMetadata(DataTable::COLUMN_AGGREGATION_OPS_METADATA_NAME, ['media_kind' => 'skip', 'media_length' => 'skip']);
        });
        $table->queueFilter('ColumnCallbackReplace', ['media_kind', function ($kind) {
            return (int) $kind === MediaReport::AUDIO ? 'audio' : 'video';
        }]);

        return $table;
    }

    /**
     * The pages a video or recording was on, the page it was seen most on first, with
     * nb_media_impressions and nb_media_plays.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param int $idSubtable idsubdatatable of the row of getMedia
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getPages($idSite, $period, $date, $idSubtable, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $table = Archive::createDataTableFromArchive(Media::RECORD, $idSite, $period, $date, $segment, false, false, $idSubtable);
        $table->filter('Sort', ['nb_media_impressions', 'desc']);

        return $table;
    }

    /**
     * The kinds of device a video or recording was seen on, the most seen first, with
     * nb_media_impressions and nb_media_plays.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param string $name the label of the row of getMedia
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getDevices($idSite, $period, $date, $name, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $table = $this->rowsOfMedia(Media::DEVICES, $idSite, $period, $date, $name, $segment);
        $table->filter('Sort', ['nb_media_impressions', 'desc']);
        $table->filter('ColumnCallbackReplace', ['label', 'Piwik\\Plugins\\DevicesDetection\\getDeviceTypeLabel']);

        return $table;
    }

    /**
     * The sizes of the picture a video was played in, as 1920x1080, the most played first, with
     * nb_media_plays. A play is counted with the latest size it had.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param string $name the label of the row of getMedia
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getSizes($idSite, $period, $date, $name, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $table = $this->rowsOfMedia(Media::SIZES, $idSite, $period, $date, $name, $segment);
        $table->filter('Sort', ['nb_media_plays', 'desc']);

        return $table;
    }

    /**
     * Who played a broadcast by the clock: a row for each minute someone played it in, the
     * earliest first, labelled with the minute in the timezone of the website, with
     * nb_media_viewers. A broadcast is a video or recording without a length.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param string $name the label of the row of getMedia
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getViewers($idSite, $period, $date, $name, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $timezone = Site::getTimezoneFor($idSite);
        $table = $this->rowsOfMedia(Viewers::RECORD, $idSite, $period, $date, $name, $segment);
        $table->filter('Sort', ['label', 'asc']);
        $table->filter('ColumnCallbackReplace', ['label', function ($minute) use ($timezone) {
            return Date::factory($minute)->setTimezone($timezone)->toString(Viewers::MINUTE);
        }]);

        return $table;
    }

    /**
     * What is played on a website right now and in the last minutes, read from what the tracker
     * stored and not from the reports:
     *
     * - playing: the plays that go on now
     * - started: the plays that started in the last minutes
     * - minutes: for each of the last minutes, the earliest first, the plays that went on in it
     * - media: a row for each video or recording that was played in the last minutes, with
     *   label, kind (video or audio), length in seconds, playing and started
     *
     * A play goes on when its player said so less than 45 seconds ago.
     *
     * @param int $idSite
     * @param int $lastMinutes
     * @return array<string, mixed>
     */
    public function getLive($idSite, $lastMinutes = 30)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $lastMinutes = max(1, min(self::MAX_LIVE_MINUTES, (int) $lastMinutes));
        $now = Date::getNowTimestamp();
        $from = $now - $lastMinutes * 60;
        $live = ['playing' => 0, 'started' => 0, 'minutes' => array_fill(0, $lastMinutes, 0), 'media' => []];

        // ponytail: reads the latest plays on every call. Count in SQL if a website has more at a time.
        foreach ((new LogMedia())->getPlaysSince((int) $idSite, Date::factory($from)->getDatetime(), self::MAX_LIVE_PLAYS) as $play) {
            $last = strtotime($play['last_time'] . ' UTC');
            $start = min($last, strtotime(($play['first_play_time'] ?? $play['last_time']) . ' UTC'));
            $playing = (int) ($play['playing'] && $last >= $now - self::SECONDS_STILL_PLAYING);
            $started = (int) ($start >= $from);
            $end = $playing ? $now : $last;

            for ($minute = max(0, intdiv($start - $from, 60)); $minute < $lastMinutes && $from + $minute * 60 <= $end; $minute++) {
                $live['minutes'][$minute]++;
            }

            $name = $play['media_name'];
            $live['media'][$name] = $live['media'][$name] ?? ['label' => $name, 'kind' => 'video', 'length' => 0, 'playing' => 0, 'started' => 0];
            $live['media'][$name]['kind'] = (int) $play['kind'] === MediaReport::AUDIO ? 'audio' : 'video';
            $live['media'][$name]['length'] = max($live['media'][$name]['length'], (int) $play['length']);
            $live['media'][$name]['playing'] += $playing;
            $live['media'][$name]['started'] += $started;
            $live['playing'] += $playing;
            $live['started'] += $started;
        }

        $live['media'] = array_values($live['media']);
        usort($live['media'], function (array $one, array $other) {
            return [$other['playing'], $other['started']] <=> [$one['playing'], $one['started']];
        });

        return $live;
    }

    /**
     * The rows of one video in a record that has a row for each video and something more,
     * labelled with what the more is.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param string $name
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    private function rowsOfMedia(string $record, $idSite, $period, $date, $name, $segment)
    {
        // The name comes encoded for HTML through the API and as it is from PHP. It is stored encoded.
        $prefix = Common::sanitizeInputValue(Common::unsanitizeInputValue((string) $name)) . Media::SEPARATOR;

        $table = Archive::createDataTableFromArchive($record, $idSite, $period, $date, $segment);
        $table->filter(function (DataTable $table) use ($prefix) {
            foreach ($table->getRows() as $id => $row) {
                $label = (string) $row->getColumn('label');
                if (strpos($label, $prefix) === 0) {
                    $row->setColumn('label', substr($label, strlen($prefix)));
                } else {
                    $table->deleteRow($id);
                }
            }
        });

        return $table;
    }
}
