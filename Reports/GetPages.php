<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Reports;

use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;
use Piwik\Plugins\RebelMedia\Categories\MediaCategory;
use Piwik\Plugins\RebelMedia\Columns\MediaPage;
use Piwik\Plugins\RebelMedia\Metrics\Ratio;

/**
 * The pages of one video or recording, under its row in the table.
 */
class GetPages extends Report
{
    protected function init()
    {
        parent::init();

        $this->name = Piwik::translate('RebelMedia_PagesItIsOn');
        $this->categoryId = MediaCategory::ID;
        $this->dimension = new MediaPage();
        $this->metrics = ['nb_media_impressions', 'nb_media_plays'];
        $this->processedMetrics = [Ratio::playRate()];
        $this->defaultSortColumn = 'nb_media_impressions';
        $this->isSubtableReport = true;
        $this->order = 2;
    }

    public function configureView(ViewDataTable $view)
    {
        $view->config->columns_to_display = ['label', 'nb_media_impressions', 'media_play_rate', 'nb_media_plays'];
        $view->config->show_exclude_low_population = false;
    }
}
