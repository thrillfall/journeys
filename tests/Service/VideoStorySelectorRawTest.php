<?php
namespace OCA\Journeys\Tests\Service;

use OCA\Journeys\Model\Image;
use OCA\Journeys\Service\VideoStorySelector;
use PHPUnit\Framework\TestCase;

class VideoStorySelectorRawTest extends TestCase {
    private function photo(int $id, int $minute, string $name): Image {
        return new Image($id, "files/DCIM/$name", date('Y-m-d H:i:s', 1_700_000_000 + $minute * 60), null, null, 4000, 3000, cameraMake: 'Pentax');
    }

    public function testRawFilesAreLeftOutOfVideos(): void {
        $items = [
            $this->photo(1, 0, 'IMGP0001.JPG'),
            $this->photo(2, 1, 'IMGP0001.DNG'),
            $this->photo(3, 10, 'DSC_0002.NEF'),
            $this->photo(4, 20, 'IMG_0003.cr3'),
            $this->photo(5, 30, 'IMG_0004.heic'),
        ];

        $selected = (new VideoStorySelector())->selectImages('u', $items, 5, 80, false, 'portrait');

        $this->assertSame([1, 5], array_map(fn(Image $img) => $img->fileid, $selected));
    }

    public function testRawPhotosStayUsableForClustering(): void {
        $raw = $this->photo(1, 0, 'IMGP0001.dng');

        $this->assertTrue($raw->isRaw());
        $this->assertTrue($raw->isUsable());
    }

    public function testOrdinaryFormatsAreNotRaw(): void {
        foreach (['a.jpg', 'a.jpeg', 'a.png', 'a.heic', 'a.tif', 'a.webp', 'a.MP.jpg', 'raw/a.jpg'] as $path) {
            $this->assertFalse(Image::isRawFile($path), $path);
        }
    }
}
