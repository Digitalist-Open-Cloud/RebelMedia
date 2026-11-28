<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Widgets;

use Piwik\Plugins\RebelMedia\Categories\AudioSubcategory;

class GetAudio extends GetOverview
{
    protected const KIND = 'audio';
    protected const SUBCATEGORY = AudioSubcategory::ID;
    protected const NAME = AudioSubcategory::ID;
    protected const ORDER = 4;
}
