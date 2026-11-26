<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Metrics;

use Piwik\Columns\Dimension;
use Piwik\DataTable\Row;
use Piwik\Metrics\Formatter;
use Piwik\Piwik;
use Piwik\Plugin\ProcessedMetric;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
use Piwik\Plugins\RebelMedia\RebelMedia;
use Piwik\Plugins\RebelMedia\RecordBuilders\Media;

/**
 * One column of a row divided by another: a share, or an average time in seconds.
 */
class Ratio extends ProcessedMetric
{
    private string $name;
    private string $numerator;
    private string $denominator;
    private bool $isTime;

    public function __construct(string $name, string $numerator, string $denominator, bool $isTime = false)
    {
        $this->name = $name;
        $this->numerator = $numerator;
        $this->denominator = $denominator;
        $this->isTime = $isTime;
    }

    public static function playRate(): self
    {
        return new self('media_play_rate', 'nb_media_plays', 'nb_media_impressions');
    }

    /**
     * What is worked out for a video or recording.
     *
     * @return self[]
     */
    public static function ofMedia(): array
    {
        return [
            self::playRate(),
            new self('avg_media_time_watched', 'sum_media_time_watched', 'nb_media_plays', true),
            new self('avg_media_time_to_play', 'sum_media_time_to_play', 'nb_media_plays', true),
            new self('media_finish_rate', Media::getPartColumn(LogMedia::PARTS - 1), 'nb_media_plays'),
        ];
    }

    public function getName()
    {
        return $this->name;
    }

    public function getTranslatedName()
    {
        return Piwik::translate('RebelMedia_' . RebelMedia::METRICS[$this->name]);
    }

    public function getDependentMetrics()
    {
        return [$this->numerator, $this->denominator];
    }

    public function getTemporaryMetrics()
    {
        // The sum of a time is only there to work out the average.
        return $this->isTime ? [$this->numerator] : [];
    }

    public function compute(Row $row)
    {
        $numerator = (float) self::getMetric($row, $this->numerator);
        $denominator = (float) self::getMetric($row, $this->denominator);

        return Piwik::getQuotientSafe($numerator, $denominator, $this->isTime ? 0 : 4);
    }

    public function format($value, Formatter $formatter)
    {
        if (!is_numeric($value)) {
            return $value;
        }

        return $this->isTime ? $formatter->getPrettyTimeFromSeconds($value, true) : $formatter->getPrettyPercentFromQuotient($value);
    }

    public function getSemanticType(): ?string
    {
        return $this->isTime ? Dimension::TYPE_DURATION_S : Dimension::TYPE_PERCENT;
    }
}
