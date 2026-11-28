<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Dao;

use Piwik\Common;
use Piwik\Date;
use Piwik\Db;
use Piwik\DbHelper;

/**
 * One row for each video or recording a visitor had in a page view, with how much of it they played.
 * `media_key` tells the videos of a page view apart: the number the tracker of the plugin gave
 * the player, or the ID another tracker gave the play. `last_time` is when the row last heard of
 * its player, and `playing` whether it played then.
 */
class LogMedia
{
    public const TABLE = 'rebelmedia_log';

    // A video or recording is cut in this many parts of equal length. `parts` has a bit for each
    // part that was played, the first part in the lowest bit.
    public const PARTS = 20;

    private const DAYS_OF_SUGGESTIONS = 60;

    public function install(): void
    {
        DbHelper::createTable(self::TABLE, "
            `idlog` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `idsite` INT UNSIGNED NOT NULL,
            `idvisit` BIGINT UNSIGNED NOT NULL,
            `idvisitor` BINARY(8) NOT NULL,
            `server_time` DATETIME NOT NULL,
            `idpageview` CHAR(6) NOT NULL,
            `media_key` VARCHAR(40) NOT NULL,
            `media_name` VARCHAR(150) NOT NULL,
            `kind` TINYINT UNSIGNED NOT NULL,
            `player` VARCHAR(20) NOT NULL DEFAULT '',
            `length` INT UNSIGNED NOT NULL DEFAULT 0,
            `played` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `time_to_play` INT UNSIGNED NOT NULL DEFAULT 0,
            `time_watched` INT UNSIGNED NOT NULL DEFAULT 0,
            `parts` INT UNSIGNED NOT NULL DEFAULT 0,
            `width` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            `height` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            `fullscreen` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `first_play_time` DATETIME NULL,
            `last_time` DATETIME NOT NULL,
            `playing` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `page_url` VARCHAR(500) NOT NULL DEFAULT '',
            PRIMARY KEY (`idlog`),
            UNIQUE KEY `media_of_pageview` (`idvisit`, `idpageview`, `media_key`),
            KEY `site_time` (`idsite`, `server_time`),
            KEY `site_last_time` (`idsite`, `last_time`)
        ");
    }

    public function uninstall(): void
    {
        Db::dropTables([$this->table()]);
    }

    /**
     * Stores a video or recording of a page view, or brings the row it has up to date. What was
     * played stays played, but a play that turns out to be a broadcast loses its length and parts, and a play that was in full screen once stays so. The name and the
     * size of the picture are the latest: a player tells its name late and changes its quality.
     *
     * @param array<string, mixed> $row
     */
    public function record(array $row): void
    {
        $columns = array_keys($row);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)
             ON DUPLICATE KEY UPDATE
                media_name = VALUES(media_name),
                parts = IF(VALUES(played) = 1 AND VALUES(length) = 0, 0, parts),
                length = IF(VALUES(played) = 1, VALUES(length), GREATEST(length, VALUES(length))),
                played = GREATEST(played, VALUES(played)),
                time_to_play = IF(time_to_play > 0, time_to_play, VALUES(time_to_play)),
                time_watched = GREATEST(time_watched, VALUES(time_watched)),
                parts = parts | VALUES(parts),
                width = IF(VALUES(width) > 0, VALUES(width), width),
                height = IF(VALUES(height) > 0, VALUES(height), height),
                fullscreen = GREATEST(fullscreen, VALUES(fullscreen)),
                first_play_time = COALESCE(first_play_time, VALUES(first_play_time)),
                playing = IF(VALUES(last_time) >= last_time, VALUES(playing), playing),
                last_time = GREATEST(last_time, VALUES(last_time))',
            $this->table(),
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        Db::query($sql, array_values($row));
    }

    /**
     * @param int|string $idVisit
     */
    public function countForVisit($idVisit): int
    {
        return (int) Db::fetchOne('SELECT COUNT(*) FROM ' . $this->table() . ' WHERE idvisit = ?', [$idVisit]);
    }

    /**
     * The names of the videos and recordings of a website that were seen most in the last days,
     * as they are stored.
     *
     * @return string[]
     */
    public function getMostSeenNames(int $idSite, int $limit): array
    {
        return array_column(Db::fetchAll(
            'SELECT media_name FROM ' . $this->table() . '
              WHERE idsite = ? AND server_time > ?
              GROUP BY media_name ORDER BY COUNT(*) DESC, media_name LIMIT ' . max(1, $limit),
            [$idSite, Date::now()->subDay(self::DAYS_OF_SUGGESTIONS)->getDatetime()]
        ), 'media_name');
    }

    /**
     * The videos and recordings that were played in the given visits.
     *
     * @param array<int|string> $idVisits
     * @return array<int, array<string, mixed>>
     */
    public function getPlayedMediaOfVisits(array $idVisits): array
    {
        $idVisits = array_map('intval', $idVisits);
        if (!$idVisits) {
            return [];
        }

        return Db::fetchAll(
            'SELECT idvisit, server_time, media_name, kind, length, time_watched
               FROM ' . $this->table() . '
              WHERE idvisit IN (' . Common::getSqlStringFieldsArray($idVisits) . ') AND played = 1
              ORDER BY idlog',
            $idVisits
        );
    }

    /**
     * The plays of a website that were heard of since a time, as many as the limit at the most.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPlaysSince(int $idSite, string $since, int $limit): array
    {
        return Db::fetchAll(
            'SELECT media_name, kind, length, first_play_time, last_time, playing
               FROM ' . $this->table() . '
              WHERE idsite = ? AND last_time >= ? AND played = 1
              ORDER BY last_time DESC LIMIT ' . max(1, $limit),
            [$idSite, $since]
        );
    }

    private function table(): string
    {
        return Common::prefixTable(self::TABLE);
    }
}
