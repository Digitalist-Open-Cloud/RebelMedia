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
            'rmm_x' => '1280',
            'rmm_h' => '720',
            'rmm_f' => '1',
            'rmm_p' => '1',
            'pv_id' => 'aB12cd',
            'url' => "http://example.org/o'neil/podcast?email=a@example.org#player",
        ]);

        $this->assertSame([
            'idpageview' => 'aB12cd',
            'media_key' => '3',
            'media_name' => 'Episode 14',
            'kind' => MediaReport::AUDIO,
            'player' => 'html5',
            'length' => 1710,
            'played' => 1,
            'time_to_play' => 6,
            'time_watched' => 342,
            'parts' => 15,
            'width' => 1280,
            'height' => 720,
            'fullscreen' => 1,
            'playing' => 1,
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
        $this->assertSame('script', $media['player']);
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

    public function testAnImpressionSentWithTheMediaParametersOfMatomoIsRead()
    {
        $media = MediaReport::fromRequestParams([
            'ma_id' => '8C1gOQ',
            'ma_ti' => 'Episode 14',
            'ma_re' => 'https://player.example.org/audio/episode-14.mp3',
            'ma_mt' => 'audio',
            'ma_pn' => 'ExoPlayer',
            'ma_st' => '0',
            'ma_le' => '1710',
            'ma_ps' => '0',
            'url' => 'http://example.org/podcast?utm=x',
        ]);

        $this->assertSame([
            'idpageview' => '',
            'media_key' => 'ma8C1gOQ',
            'media_name' => 'Episode 14',
            'kind' => MediaReport::AUDIO,
            'player' => 'exoplayer',
            'length' => 1710,
            'played' => 0,
            'time_to_play' => 0,
            'time_watched' => 0,
            'parts' => 0,
            'width' => 0,
            'height' => 0,
            'fullscreen' => 0,
            'playing' => 0,
            'page_url' => 'http://example.org/podcast',
        ], $media);
    }

    public function testAPlaySentWithTheMediaParametersOfMatomoHasThePartsOfItsPositions()
    {
        $media = MediaReport::fromRequestParams([
            'ma_id' => '8C1gOQ',
            'ma_re' => 'https://player.example.org/video/Council%20meeting.mp4?token=abc',
            'ma_mt' => 'video',
            'ma_st' => '25',
            'ma_ttp' => '12',
            'ma_le' => '100',
            'ma_ps' => '96',
            'ma_se' => '5,10,15,20,100,x,250',
            'ma_w' => '500', 'ma_h' => '300', 'ma_fs' => '1',
            'pv_id' => 'aB12cd',
        ]);

        $this->assertSame('Council meeting', $media['media_name']);
        $this->assertSame(MediaReport::VIDEO, $media['kind']);
        $this->assertSame([1, 12, 25, 100], [$media['played'], $media['time_to_play'], $media['time_watched'], $media['length']]);
        // The seconds up to 20 are the first four parts of twenty, and 96 and 100 are in the last.
        $this->assertSame(0b1111 | 1 << 19, $media['parts']);
        $this->assertSame('', $media['idpageview']);
    }

    public function testAPlayWithoutALengthHasNoParts()
    {
        $media = MediaReport::fromRequestParams(['ma_id' => 'a', 'ma_ti' => 'Live', 'ma_st' => '40', 'ma_ps' => '40', 'ma_se' => '5,10']);

        $this->assertSame([1, 40, 0], [$media['played'], $media['time_watched'], $media['parts']]);
    }

    public function testAnIdThatIsLongOrHasOtherSignsIsStoredAsAKeyOfItsOwn()
    {
        $key = function ($id) {
            return MediaReport::fromRequestParams(['ma_id' => $id, 'ma_ti' => 'Intro'])['media_key'];
        };

        $this->assertSame('ma' . md5('a b'), $key('a b'));
        $this->assertSame('ma' . md5(str_repeat('a', 39)), $key(str_repeat('a', 39)));
        $this->assertSame('ma42', $key(42));
        $this->assertNotSame($key("x' OR 1=1"), $key("x' OR 1=2"));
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
            [['rmm_n' => 'Intro', 'rmm_i' => '256']],
            [['rmm_n' => 'Intro', 'rmm_i' => '-1']],
            [['rmm_n' => 'Intro', 'rmm_i' => 'first']],
            [['ma_id' => '', 'ma_ti' => 'Intro']],
            [['ma_id' => ['a'], 'ma_ti' => 'Intro']],
            [['ma_id' => 'a']],
            [['ma_ti' => 'Intro']],
        ];
    }
}
