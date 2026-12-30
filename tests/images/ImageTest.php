<?php

namespace App\images;

class ImageTest extends \PHPUnit\Framework\TestCase
{
    public function testFromString(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/og-card.png';
        $string_image = file_get_contents($image_filepath);
        assert($string_image !== false);

        $image = Image::fromString($string_image);

        $this->assertInstanceOf(Image::class, $image);
    }

    public function testFromStringFailsIfImageIsCorrupted(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Cannot create an image from the given string');

        $image_filepath = \App\Configuration::$app_path . '/tests/fixtures/images/corrupted.png';
        $string_image = file_get_contents($image_filepath);
        assert($string_image !== false);

        Image::fromString($string_image);
    }

    public function testFromStringFailsIfImageDimensionsAreTooLarge(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The image is too large (10000x10000px)');

        $image_filepath = \App\Configuration::$app_path . '/tests/fixtures/images/too-large.png';
        $string_image = file_get_contents($image_filepath);
        assert($string_image !== false);

        Image::fromString($string_image);
    }

    /**
     * @param array{int, int} $initial_size
     * @param array{int, int} $destination_size
     * @param array{
     *     'x': int,
     *     'y': int,
     *     'width': int,
     *     'height': int,
     * } $expected_rect
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resizeProvider')]
    public function testResizeRectangle(array $initial_size, array $destination_size, array $expected_rect): void
    {
        $src_rect = Image::resizeRectangle($initial_size, $destination_size);

        $this->assertSame($expected_rect['x'], $src_rect['x']);
        $this->assertSame($expected_rect['y'], $src_rect['y']);
        $this->assertSame($expected_rect['width'], $src_rect['width']);
        $this->assertSame($expected_rect['height'], $src_rect['height']);
    }

    /**
     * @return array<array{
     *     array{int, int},
     *     array{int, int},
     *     array{
     *         'x': int,
     *         'y': int,
     *         'width': int,
     *         'height': int,
     *     },
     * }>
     */
    public static function resizeProvider(): array
    {
        return [
            [
                [800, 600],
                [300, 150],
                [
                    'x' => 0,
                    'y' => 100,
                    'width' => 800,
                    'height' => 400,
                ],
            ],
            [
                [800, 600],
                [1000, 200],
                [
                    'x' => 0,
                    'y' => 220,
                    'width' => 800,
                    'height' => 160,
                ],
            ],
            [
                [300, 150],
                [300, 150],
                [
                    'x' => 0,
                    'y' => 0,
                    'width' => 300,
                    'height' => 150,
                ],
            ],
            [
                [1500, 600],
                [300, 150],
                [
                    'x' => 150,
                    'y' => 0,
                    'width' => 1200,
                    'height' => 600,
                ],
            ],
        ];
    }

    /**
     * @param array{int, int} $initial_size
     * @param array{int, int, int, int} $expected_src
     * @param array{int, int, int, int} $expected_dst
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('coverProvider')]
    public function testCoverRectangles(array $initial_size, array $expected_src, array $expected_dst): void
    {
        [$src_rect, $dst_rect] = Image::coverRectangles($initial_size, [400, 400]);

        $this->assertSame($expected_src, array_values($src_rect));
        $this->assertSame($expected_dst, array_values($dst_rect));
    }

    /**
     * @return array<string, array{
     *     array{int, int},
     *     array{int, int, int, int},
     *     array{int, int, int, int},
     * }>
     */
    public static function coverProvider(): array
    {
        return [
            'landscape is cropped' => [[1200, 600], [300, 0, 600, 600], [0, 0, 400, 400]],
            'slightly tall is cropped' => [[800, 1000], [0, 100, 800, 800], [0, 0, 400, 400]],
            'tall is kept whole' => [[800, 1600], [0, 0, 800, 1600], [100, 0, 200, 400]],
            'small is not enlarged' => [[100, 100], [0, 0, 100, 100], [150, 150, 100, 100]],
            'small and tall is not enlarged' => [[100, 200], [0, 0, 100, 200], [150, 100, 100, 200]],
            'wide and low is cropped but not enlarged' => [[1000, 200], [300, 0, 400, 200], [0, 100, 400, 200]],
            'extremely tall keeps at least one pixel' => [[1, 10000], [0, 0, 1, 10000], [199, 0, 1, 400]],
        ];
    }

    public function testResizeCoverFillsEmptySpaceWithTransparency(): void
    {
        $resource = imagecreatetruecolor(100, 200);
        assert($resource !== false);
        imagefill($resource, 0, 0, 0xff0000);
        $image = new Image($resource);
        $filepath = \App\Configuration::$tmp_path . '/' . \Minz\Random::hex(16) . '.webp';

        $image->resizeCover(400, 400);
        $image->save($filepath);

        $cover = imagecreatefromwebp($filepath);
        @unlink($filepath);
        assert($cover !== false);
        $this->assertSame(400, imagesx($cover));
        $this->assertSame(400, imagesy($cover));
        $this->assertSame(127, imagecolorsforindex($cover, (int) imagecolorat($cover, 0, 0))['alpha']);
        $this->assertSame(0, imagecolorsforindex($cover, (int) imagecolorat($cover, 200, 200))['alpha']);
    }
}
