<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PictureStorageTest extends TestCase
{
    /** @var array{0: array<string, mixed>, 1: array<string, mixed>} */
    private array $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = [$_SERVER, $_ENV];
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_ENV] = $this->original;
        parent::tearDown();
    }

    public function test_pictures_stay_on_this_computer_without_r2(): void
    {
        $this->setEnv(['R2_BUCKET' => '']);

        $this->assertSame('local', $this->publicDisk()['driver']);
    }

    public function test_pictures_go_to_r2_when_a_bucket_is_set(): void
    {
        $this->setEnv([
            'R2_BUCKET' => 'pictures',
            'R2_ENDPOINT' => 'https://account.r2.cloudflarestorage.com',
            'R2_ACCESS_KEY_ID' => 'test',
            'R2_SECRET_ACCESS_KEY' => 'test',
            'R2_PUBLIC_URL' => 'https://pub-example.r2.dev',
        ]);

        $disk = $this->publicDisk();

        $this->assertSame('s3', $disk['driver']);
        $this->assertTrue($disk['throw']);
        // Browsers load pictures from the public address, never from the private endpoint.
        $this->assertSame('https://pub-example.r2.dev/characters/1/a.jpg', Storage::build($disk)->url('characters/1/a.jpg'));
    }

    /**
     * Both places, because env() looks in $_SERVER first and a .env file fills both.
     *
     * @param  array<string, string>  $values
     */
    private function setEnv(array $values): void
    {
        $_SERVER = [...$_SERVER, ...$values];
        $_ENV = [...$_ENV, ...$values];
    }

    /** @return array<string, mixed> */
    private function publicDisk(): array
    {
        return (require config_path('filesystems.php'))['disks']['public'];
    }
}
