<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

final class UnitPhotoTest extends DbTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/mg_photo_test_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        putenv('PRIVATE_STORAGE_DIR=' . $this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/unit-photos/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir . '/unit-photos');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function jpeg(int $w = 1600, int $h = 1200): string
    {
        $im = imagecreatetruecolor($w, $h);
        \assert($im instanceof \GdImage);
        imagefill($im, 0, 0, (int) imagecolorallocate($im, 30, 140, 120));
        ob_start();
        imagejpeg($im);

        return (string) ob_get_clean();
    }

    private function upload(int $unitId, string $name, string $bytes): Response
    {
        return $this->app()->kernel()->handle(new Request('POST', "/api/units/{$unitId}/photo", [], [], [
            'accept' => 'application/json', 'x-csrf-token' => $this->app()->csrf()->token(),
        ], [], '10.0.0.1', '', ['photo' => ['name' => $name, 'error' => UPLOAD_ERR_OK, 'content' => $bytes]]));
    }

    private function key(int $unitId): ?string
    {
        $v = self::pdo()->query("SELECT photo_path FROM units WHERE id = {$unitId}")->fetchColumn();

        return is_string($v) ? $v : null;
    }

    public function testUploadStoresTwoWebpSizesOutsideWebroot(): void
    {
        $this->login();
        $this->unit(1);
        self::assertSame(201, $this->upload(1, 'motor.jpg', $this->jpeg())->status);
        $key = $this->key(1);
        self::assertNotNull($key);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);

        foreach (['full' => 800, 'thumb' => 240] as $size => $max) {
            $file = "{$this->dir}/unit-photos/{$key}-{$size}.webp";
            self::assertFileExists($file);
            $info = getimagesize($file);
            self::assertIsArray($info);
            self::assertSame('image/webp', $info['mime']);
            self::assertSame($max, $info[0]);
        }
    }

    public function testRejectsFakeOversizedAndBadExtension(): void
    {
        $this->login();
        $this->unit(1);
        self::assertSame(422, $this->upload(1, 'x.jpg', '<html>bukan gambar</html>')->status);
        self::assertSame(422, $this->upload(1, 'x.jpg.php', $this->jpeg(10, 10))->status);
        $res = $this->upload(1, 'besar.jpg', str_repeat('A', 3 * 1024 * 1024 + 1));
        self::assertSame(422, $res->status);
        self::assertStringContainsString('3 MB', (string) json_encode($res->jsonBody()));
        self::assertNull($this->key(1));
    }

    public function testReplaceDeletesOldFiles(): void
    {
        $this->login();
        $this->unit(1);
        $this->upload(1, 'a.jpg', $this->jpeg());
        $old = $this->key(1);
        $this->upload(1, 'b.jpg', $this->jpeg());
        $new = $this->key(1);
        self::assertNotSame($old, $new);
        self::assertFileDoesNotExist("{$this->dir}/unit-photos/{$old}-full.webp");
        self::assertFileExists("{$this->dir}/unit-photos/{$new}-full.webp");
    }

    public function testServeWithCacheHeadersAndEtag(): void
    {
        $this->login();
        $this->unit(1);
        $this->upload(1, 'a.jpg', $this->jpeg());
        $key = $this->key(1);
        $res = $this->request('GET', '/api/units/1/photo', [], []);
        self::assertSame(200, $res->status);
        self::assertSame('image/webp', $res->headers['Content-Type']);
        self::assertSame('private, max-age=86400', $res->headers['Cache-Control']);
        $etag = $res->headers['ETag'];
        self::assertSame('"' . $key . '-full"', $etag);

        $again = $this->request('GET', '/api/units/1/photo', [], ['if-none-match' => $etag]);
        self::assertSame(304, $again->status);
    }

    public function testDeleteRemovesFilesAndFallsBackTo404(): void
    {
        $this->login();
        $this->unit(1);
        $this->upload(1, 'a.jpg', $this->jpeg());
        $key = $this->key(1);
        [$st] = $this->api('POST', '/api/units/1/photo/delete');
        self::assertSame(200, $st);
        self::assertNull($this->key(1));
        self::assertFileDoesNotExist("{$this->dir}/unit-photos/{$key}-thumb.webp");
        self::assertSame(404, $this->request('GET', '/api/units/1/photo')->status);
    }

    public function testPhotoRequiresLogin(): void
    {
        $this->unit(1);
        self::assertContains($this->request('GET', '/api/units/1/photo')->status, [302, 303, 401]);
    }

    public function testArmadaPageShowsThumbOrFallback(): void
    {
        $this->login();
        $this->unit(1);
        $this->unit(2);
        $this->upload(1, 'a.jpg', $this->jpeg());
        $html = $this->request('GET', '/armada')->body;
        self::assertStringContainsString('/api/units/1/photo?s=thumb', $html);
        self::assertStringNotContainsString('/api/units/2/photo', $html);
        self::assertStringContainsString('Belum ada foto', $html);
    }
}
