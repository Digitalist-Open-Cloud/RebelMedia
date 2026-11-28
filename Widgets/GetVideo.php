<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Widgets;

use Piwik\Plugins\RebelMedia\Categories\VideoSubcategory;

class GetVideo extends GetOverview
{
    protected const KIND = 'video';
    protected const SUBCATEGORY = VideoSubcategory::ID;
    protected const NAME = VideoSubcategory::ID;
    protected const ORDER = 3;
}
