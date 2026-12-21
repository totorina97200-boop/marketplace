<?php

namespace Tests\Feature;

use App\Services\PublicImageUrl;
use Aws\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicStorageConfigurationTest extends TestCase
{
    public function test_public_disk_defaults_to_local_storage(): void
    {
        $filesystems = $this->loadFilesystemsConfiguration([
            'APP_URL' => 'https://marketplace.example',
        ], ['PUBLIC_DISK_DRIVER']);

        $publicDisk = $filesystems['disks']['public'];

        $this->assertSame('local', $publicDisk['driver']);
        $this->assertSame(storage_path('app/public'), $publicDisk['root']);
        $this->assertSame('https://marketplace.example/storage', $publicDisk['url']);
        $this->assertSame('public', $publicDisk['visibility']);
    }

    public function test_public_disk_uses_cloud_s3_settings_without_acl_visibility(): void
    {
        $filesystems = $this->loadFilesystemsConfiguration([
            'PUBLIC_DISK_DRIVER' => 's3',
            'AWS_ACCESS_KEY_ID' => 'test-access-key',
            'AWS_SECRET_ACCESS_KEY' => 'test-secret-key',
            'AWS_REGION' => 'cloud-region',
            'AWS_DEFAULT_REGION' => 'fallback-region',
            'AWS_BUCKET' => 'public-bucket',
            'AWS_ENDPOINT_URL' => 'https://objects.example',
            'AWS_ENDPOINT' => 'https://legacy-objects.example',
            'AWS_URL' => 'https://cdn.example',
        ]);

        $publicDisk = $filesystems['disks']['public'];

        $this->assertSame('s3', $publicDisk['driver']);
        $this->assertSame('test-access-key', $publicDisk['key']);
        $this->assertSame('test-secret-key', $publicDisk['secret']);
        $this->assertSame('cloud-region', $publicDisk['region']);
        $this->assertSame('public-bucket', $publicDisk['bucket']);
        $this->assertSame('https://objects.example', $publicDisk['endpoint']);
        $this->assertSame('https://cdn.example', $publicDisk['url']);
        $this->assertArrayNotHasKey('visibility', $publicDisk);

        $command = new Command('PutObject', ['ACL' => 'private']);
        $publicDisk['options']['before_upload']($command);

        $this->assertFalse($command->hasParam('ACL'));
    }

    public function test_public_disk_supports_laravel_standard_s3_environment_aliases(): void
    {
        $filesystems = $this->loadFilesystemsConfiguration([
            'PUBLIC_DISK_DRIVER' => 's3',
            'AWS_DEFAULT_REGION' => 'standard-region',
            'AWS_ENDPOINT' => 'https://standard-endpoint.example',
        ], ['AWS_REGION', 'AWS_ENDPOINT_URL']);

        $publicDisk = $filesystems['disks']['public'];

        $this->assertSame('standard-region', $publicDisk['region']);
        $this->assertSame('https://standard-endpoint.example', $publicDisk['endpoint']);
    }

    public function test_private_disk_defaults_to_local_storage(): void
    {
        $filesystems = $this->loadFilesystemsConfiguration([], ['PRIVATE_DISK_DRIVER']);

        $privateDisk = $filesystems['disks']['private'];

        $this->assertSame('local', $privateDisk['driver']);
        $this->assertSame(storage_path('app/private/billing'), $privateDisk['root']);
    }

    public function test_private_disk_can_use_cloud_s3_with_private_visibility(): void
    {
        $filesystems = $this->loadFilesystemsConfiguration([
            'PRIVATE_DISK_DRIVER' => 's3',
            'AWS_ACCESS_KEY_ID' => 'test-private-access-key',
            'AWS_SECRET_ACCESS_KEY' => 'test-private-secret-key',
            'AWS_REGION' => 'private-region',
            'AWS_BUCKET' => 'private-bucket',
            'AWS_ENDPOINT_URL' => 'https://private-objects.example',
            'AWS_URL' => 'https://public-cdn.example',
        ]);

        $privateDisk = $filesystems['disks']['private'];

        $this->assertSame('s3', $privateDisk['driver']);
        $this->assertSame('test-private-access-key', $privateDisk['key']);
        $this->assertSame('test-private-secret-key', $privateDisk['secret']);
        $this->assertSame('private-region', $privateDisk['region']);
        $this->assertSame('private-bucket', $privateDisk['bucket']);
        $this->assertSame('https://private-objects.example', $privateDisk['endpoint']);
        $this->assertNull($privateDisk['url']);
        $this->assertSame('private', $privateDisk['visibility']);

        $command = new Command('PutObject', ['ACL' => 'public-read']);
        $privateDisk['options']['before_upload']($command);

        $this->assertFalse($command->hasParam('ACL'));
    }

    public function test_local_public_image_url_uses_current_request_origin_and_requires_an_existing_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/front image.png', 'test-image');
        URL::forceRootUrl('http://127.0.0.1:8000');

        try {
            $resolver = app(PublicImageUrl::class);

            $this->assertSame(
                'http://127.0.0.1:8000/storage/products/front%20image.png',
                $resolver->resolve('products/front image.png')
            );
            $this->assertNull($resolver->resolve('products/missing.png'));
        } finally {
            URL::forceRootUrl(null);
        }
    }

    /**
     * @param  array<string, string>  $environment
     * @param  array<int, string>  $unset
     * @return array<string, mixed>
     */
    private function loadFilesystemsConfiguration(array $environment, array $unset = []): array
    {
        $names = array_unique([...array_keys($environment), ...$unset]);
        $original = [];

        foreach ($names as $name) {
            $original[$name] = [
                'env_exists' => array_key_exists($name, $_ENV),
                'env_value' => $_ENV[$name] ?? null,
                'server_exists' => array_key_exists($name, $_SERVER),
                'server_value' => $_SERVER[$name] ?? null,
                'process_value' => getenv($name),
            ];

            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        foreach ($environment as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name.'='.$value);
        }

        try {
            return require config_path('filesystems.php');
        } finally {
            foreach ($original as $name => $values) {
                if ($values['env_exists']) {
                    $_ENV[$name] = $values['env_value'];
                } else {
                    unset($_ENV[$name]);
                }

                if ($values['server_exists']) {
                    $_SERVER[$name] = $values['server_value'];
                } else {
                    unset($_SERVER[$name]);
                }

                if ($values['process_value'] === false) {
                    putenv($name);
                } else {
                    putenv($name.'='.$values['process_value']);
                }
            }
        }
    }
}
