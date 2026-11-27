<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\RecordBuilders;

use Piwik\ArchiveProcessor;
use Piwik\ArchiveProcessor\Record;
use Piwik\ArchiveProcessor\RecordBuilder;
use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\DataAccess\LogQueryBuilder;
use Piwik\DataTable;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

/**
 * The videos and recordings of a period: a row for each with how often it was seen and played,
 * and how many of the plays had each of its parts. Under a row are the pages it was on.
 */
class Media extends RecordBuilder
{
    public const RECORD = 'RebelMedia_media';

    // A row for each video and kind of device, labelled with the name, this and the kind of device.
    public const DEVICES = 'RebelMedia_devices';

    // A row for each video and size of the picture it was played in, labelled as DEVICES is.
    public const SIZES = 'RebelMedia_sizes';

    // Never in a name: a name is stored encoded for HTML.
    public const SEPARATOR = ' > ';

    private const MAX_PAGES_OF_A_VIDEO = 100;

    public function __construct()
    {
        $maxRows = (int) Config::getInstance()->General['datatable_archiving_maximum_rows_standard'];
        parent::__construct($maxRows ?: null, self::MAX_PAGES_OF_A_VIDEO, 'nb_media_impressions', ['media_length' => 'max', 'media_kind' => 'max']);
    }

    public function getRecordMetadata(ArchiveProcessor $archiveProcessor): array
    {
        return [Record::make(Record::TYPE_BLOB, self::RECORD), Record::make(Record::TYPE_BLOB, self::DEVICES), Record::make(Record::TYPE_BLOB, self::SIZES)];
    }

    protected function aggregate(ArchiveProcessor $archiveProcessor): array
    {
        // These count videos, so the rows are not to be grouped to one for each visit.
        $queryBuilder = StaticContainer::get(LogQueryBuilder::class);
        $grouping = $queryBuilder->getForcedInnerGroupBySubselect();
        $queryBuilder->forceInnerGroupBySubselect(LogQueryBuilder::FORCE_INNER_GROUP_BY_NO_SUBSELECT);
        try {
            return [
                self::RECORD => $this->countMedia($archiveProcessor),
                self::DEVICES => $this->countDevices($archiveProcessor),
                self::SIZES => $this->countSizes($archiveProcessor),
            ];
        } finally {
            $queryBuilder->forceInnerGroupBySubselect($grouping);
        }
    }

    private function countMedia(ArchiveProcessor $archiveProcessor): DataTable
    {
        $logAggregator = $archiveProcessor->getLogAggregator();
        $log = LogMedia::TABLE;

        $parts = '';
        for ($part = 0; $part < LogMedia::PARTS; $part++) {
            $parts .= ", SUM($log.parts >> $part & 1) AS " . self::getPartColumn($part);
        }

        $query = $logAggregator->generateQuery(
            "$log.media_name AS label, MAX($log.kind) AS media_kind, MAX($log.length) AS media_length, COUNT(*) AS nb_media_impressions,
             SUM($log.played) AS nb_media_plays, SUM($log.time_watched) AS sum_media_time_watched, SUM($log.time_to_play) AS sum_media_time_to_play,
             SUM($log.fullscreen) AS nb_media_fullscreen" . $parts,
            [$log],
            $logAggregator->getWhereStatement($log, 'server_time'),
            'label',
            'nb_media_impressions DESC'
        );

        $table = new DataTable();
        foreach ($logAggregator->getDb()->fetchAll($query['sql'], $query['bind']) as $media) {
            $table->addRowFromSimpleArray(array_map('intval', array_slice($media, 1)) + ['label' => $media['label']]);
        }

        $query = $logAggregator->generateQuery(
            "$log.media_name AS media_name, $log.page_url AS label, COUNT(*) AS nb_media_impressions, SUM($log.played) AS nb_media_plays",
            [$log],
            $logAggregator->getWhereStatement($log, 'server_time'),
            'media_name, label',
            'nb_media_impressions DESC'
        );
        foreach ($logAggregator->getDb()->fetchAll($query['sql'], $query['bind']) as $page) {
            $row = $table->getRowFromLabel($page['media_name']);
            if ($row) {
                $pages = $row->getSubtable() ?: $row->setSubtable(new DataTable());
                $pages->addRowFromSimpleArray(['label' => $page['label'], 'nb_media_impressions' => (int) $page['nb_media_impressions'], 'nb_media_plays' => (int) $page['nb_media_plays']]);
            }
        }

        return $table;
    }

    private function countDevices(ArchiveProcessor $archiveProcessor): DataTable
    {
        $logAggregator = $archiveProcessor->getLogAggregator();
        $log = LogMedia::TABLE;

        // The device is known from the visit a video belongs to.
        $query = $logAggregator->generateQuery(
            "$log.media_name AS media_name, log_visit.config_device_type AS device, COUNT(*) AS nb_media_impressions, SUM($log.played) AS nb_media_plays",
            [$log, 'log_visit'],
            $logAggregator->getWhereStatement($log, 'server_time'),
            'media_name, device',
            'nb_media_impressions DESC'
        );

        $table = new DataTable();
        foreach ($logAggregator->getDb()->fetchAll($query['sql'], $query['bind']) as $row) {
            $table->addRowFromSimpleArray([
                'label' => $row['media_name'] . self::SEPARATOR . ($row['device'] ?? 'xx'),
                'nb_media_impressions' => (int) $row['nb_media_impressions'],
                'nb_media_plays' => (int) $row['nb_media_plays'],
            ]);
        }

        return $table;
    }

    private function countSizes(ArchiveProcessor $archiveProcessor): DataTable
    {
        $logAggregator = $archiveProcessor->getLogAggregator();
        $log = LogMedia::TABLE;

        $query = $logAggregator->generateQuery(
            "$log.media_name AS media_name, CONCAT($log.width, 'x', $log.height) AS size, COUNT(*) AS nb_media_plays",
            [$log],
            $logAggregator->getWhereStatement($log, 'server_time', "$log.played = 1 AND $log.width > 0 AND $log.height > 0"),
            'media_name, size',
            'nb_media_plays DESC'
        );

        $table = new DataTable();
        foreach ($logAggregator->getDb()->fetchAll($query['sql'], $query['bind']) as $row) {
            $table->addRowFromSimpleArray(['label' => $row['media_name'] . self::SEPARATOR . $row['size'], 'nb_media_plays' => (int) $row['nb_media_plays']]);
        }

        return $table;
    }

    /**
     * The column with the plays that had a part, 0 for the first part.
     */
    public static function getPartColumn(int $part): string
    {
        return 'nb_media_part_' . $part;
    }
}
