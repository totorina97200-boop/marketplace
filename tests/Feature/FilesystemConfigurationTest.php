<?php

namespace Tests\Feature;

use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

class FilesystemConfigurationTest extends TestCase
{
    public function test_s3_public_disk_upload_omits_acl_without_making_a_network_request(): void
    {
        $uploadedCommand = null;
        $uploadedRequest = null;
        $handler = new MockHandler([
            static function (
                CommandInterface $command,
                RequestInterface $request
            ) use (&$uploadedCommand, &$uploadedRequest): Result {
                $uploadedCommand = $command;
                $uploadedRequest = $request;

                return new Result(['ETag' => '"test-etag"']);
            },
        ]);

        $disk = config('filesystems.disks.s3');
        $disk['key'] = 'test-access-key';
        $disk['secret'] = 'test-secret-key';
        $disk['region'] = 'us-east-1';
        $disk['bucket'] = 'marketplace-test-bucket';
        $disk['endpoint'] = 'https://s3.test.invalid';
        $disk['use_path_style_endpoint'] = true;
        $disk['handler'] = $handler;
        $disk['retries'] = 0;
        config(['filesystems.disks.public' => $disk]);
        Storage::forgetDisk('public');

        $filesystem = Storage::disk('public');

        $this->assertTrue($disk['throw']);
        $this->assertTrue($disk['report']);
        $this->assertInstanceOf(AwsS3V3Adapter::class, $filesystem->getAdapter());
        $this->assertTrue($filesystem->put('products/test.txt', 'private object'));
        $this->assertInstanceOf(CommandInterface::class, $uploadedCommand);
        $this->assertFalse($uploadedCommand->hasParam('ACL'));
        $this->assertFalse($uploadedRequest->hasHeader('x-amz-acl'));
        $this->assertSame('private object', (string) $uploadedRequest->getBody());
    }
}
