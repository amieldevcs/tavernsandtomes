<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PictureStorageTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['R2_BUCKET', 'R2_ENDPOINT', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'R2_PUBLIC_URL'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
        parent::tearDown();
    }

    public function test_pictures_stay_on_this_computer_without_r2(): void
    {
        $this->assertSame('local', $this->publicDisk()['driver']);
    }

    public function test_pictures_go_to_r2_when_a_bucket_is_set(): void
    {
        $_ENV['R2_BUCKET'] = 'pictures';
        $_ENV['R2_ENDPOINT'] = 'https://account.r2.cloudflarestorage.com';
        $_ENV['R2_ACCESS_KEY_ID'] = 'test';
        $_ENV['R2_SECRET_ACCESS_KEY'] = 'test';
        $_ENV['R2_PUBLIC_URL'] = 'https://pub-example.r2.dev';

        $disk = $this->publicDisk();

        $this->assertSame('s3', $disk['driver']);
        $this->assertTrue($disk['throw']);
        // Browsers load pictures from the public address, never from the private endpoint.
        $this->assertSame('https://pub-example.r2.dev/characters/1/a.jpg', Storage::build($disk)->url('characters/1/a.jpg'));
    }

    /** @return array<string, mixed> */
    private function publicDisk(): array
    {
        return (require config_path('filesystems.php'))['disks']['public'];
    }
}
