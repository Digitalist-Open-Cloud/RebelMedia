<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\RebelMedia\Tracker\MediaReport;

/**
 * @group RebelMedia
 * @group Plugins
 */
class MediaReportTest extends TestCase
{
    public function testAPlayedRecordingIsRead()
    {
        $media = MediaReport::fromRequestParams([
            'rmm_n' => ' Episode 14 ',
            'rmm_i' => '3',
            'rmm_k' => 'a',
            'rmm_y' => 'html5',
            'rmm_l' => '1710',
            'rmm_s' => '1',
            'rmm_w' => '6',
            'rmm_t' => '342',
            'rmm_b' => '15',
            'pv_id' => 'aB12cd',
            'url' => "http://example.org/o'neil/podcast?email=a@example.org#player",
        ]);

        $this->assertSame([
            'idpageview' => 'aB12cd',
            'media_index' => 3,
            'media_name' => 'Episode 14',
            'kind' => MediaReport::AUDIO,
            'player' => 'html5',
            'length' => 1710,
            'played' => 1,
            'time_to_play' => 6,
            'time_watched' => 342,
            'parts' => 15,
            'page_url' => 'http://example.org/o&#039;neil/podcast',
        ], $media);
    }

    public function testWhatIsNotPlayedHasNoTimeAndNoParts()
    {
        $media = MediaReport::fromRequestParams(['rmm_n' => 'Intro', 'rmm_s' => '0', 'rmm_t' => '50', 'rmm_b' => '7', 'rmm_w' => '3']);

        $this->assertSame([0, 0, 0, 0], [$media['played'], $media['time_to_play'], $media['time_watched'], $media['parts']]);
        $this->assertSame(MediaReport::VIDEO, $media['kind']);
    }

    public function testValuesThatCanNotBeRightAreBroughtWithinTheirLimits()
    {
        $media = MediaReport::fromRequestParams([
            'rmm_n' => str_repeat('é', 400),
            'rmm_y' => '<script>',
            'rmm_l' => '99999999',
            'rmm_s' => '1',
            'rmm_t' => '-5',
            'rmm_b' => '99999999',
            'pv_id' => "x' OR 1=1",
            'url' => ['not', 'a', 'text'],
        ]);

        $this->assertSame(150, mb_strlen($media['media_name']));
        $this->assertSame('', $media['player']);
        $this->assertSame(86400, $media['length']);
        $this->assertSame(0, $media['time_watched']);
        $this->assertSame(0xFFFFF, $media['parts']);
        $this->assertSame('', $media['idpageview']);
        $this->assertSame('', $media['page_url']);
    }

    public function testANameIsStoredEncodedAndWithinItsColumn()
    {
        $media = MediaReport::fromRequestParams(['rmm_n' => str_repeat('<', 150)]);

        $this->assertSame(150, strlen($media['media_name']));
        $this->assertStringStartsWith('&lt;', $media['media_name']);
    }

    /**
     * @dataProvider getUnusableRequests
     */
    public function testARequestWithoutANameOrWithAnIndexOutsideThePageIsNotUsed(array $params)
    {
        $this->assertNull(MediaReport::fromRequestParams($params));
    }

    public function getUnusableRequests(): array
    {
        return [
            [[]],
            [['rmm_n' => '  ']],
            [['rmm_n' => ['a']]],
            [['rmm_n' => 'Intro', 'rmm_i' => '20']],
            [['rmm_n' => 'Intro', 'rmm_i' => '-1']],
            [['rmm_n' => 'Intro', 'rmm_i' => 'first']],
        ];
    }
}
