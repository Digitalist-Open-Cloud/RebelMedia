<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Reports;

use Piwik\DataTable;
use Piwik\Metrics\Formatter;
use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;
use Piwik\Plugins\RebelMedia\Categories\MediaCategory;
use Piwik\Plugins\RebelMedia\Categories\TableSubcategory;
use Piwik\Plugins\RebelMedia\Columns\MediaName;
use Piwik\Plugins\RebelMedia\Metrics\Ratio;
use Piwik\Report\ReportWidgetFactory;
use Piwik\Widget\WidgetsList;

/**
 * The videos and recordings as a table of Matomo, to export, to email and to follow a row over time.
 */
class GetMedia extends Report
{
    protected function init()
    {
        parent::init();

        $this->name = Piwik::translate('RebelMedia_Names');
        $this->documentation = Piwik::translate('RebelMedia_MediaReportDocumentation');
        $this->categoryId = MediaCategory::ID;
        $this->subcategoryId = TableSubcategory::ID;
        $this->dimension = new MediaName();
        $this->metrics = ['nb_media_impressions', 'nb_media_plays'];
        $this->processedMetrics = Ratio::ofMedia();
        $this->defaultSortColumn = 'nb_media_impressions';
        $this->actionToLoadSubTables = 'getPages';
        $this->supportsFlatten = false;
        $this->order = 1;
    }

    public function configureWidgets(WidgetsList $widgetsList, ReportWidgetFactory $factory)
    {
        $widgetsList->addWidgetConfig($factory->createWidget()->setIsWide());
    }

    public function configureView(ViewDataTable $view)
    {
        $view->config->columns_to_display = [
            'label', 'media_kind', 'media_length', 'nb_media_impressions', 'media_play_rate', 'nb_media_plays',
            'avg_media_time_to_play', 'avg_media_time_watched', 'media_finish_rate',
        ];
        $view->config->addTranslations([
            'label' => Piwik::translate('RebelMedia_Name'),
            'media_kind' => Piwik::translate('RebelMedia_Kind'),
            'media_length' => Piwik::translate('RebelMedia_Length'),
        ]);
        $view->requestConfig->filter_sort_column = 'nb_media_impressions';
        $view->requestConfig->filter_sort_order = 'desc';
        $view->config->show_all_views_icons = false;
        $view->config->show_exclude_low_population = false;
        $view->config->show_flatten_table = false;

        $kinds = ['video' => Piwik::translate('RebelMedia_Video'), 'audio' => Piwik::translate('RebelMedia_Audio')];
        $view->config->filters[] = function (DataTable $table) use ($kinds) {
            $formatter = new Formatter();
            foreach ($table->getRows() as $row) {
                $row->setColumn('media_kind', $kinds[$row->getColumn('media_kind')] ?? '');
                $length = (int) $row->getColumn('media_length');
                $row->setColumn('media_length', $length ? $formatter->getPrettyTimeFromSeconds($length, true) : '');
            }
        };
    }
}
