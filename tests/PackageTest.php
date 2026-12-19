<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PackageTest extends TestCase
{
    public function test_the_manifest_declares_a_standalone_library(): void
    {
        $root = dirname(__DIR__);
        $manifest = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('vnrlabs/platform-contracts', $manifest['name']);
        $this->assertSame('library', $manifest['type']);
        $this->assertSame(['php' => '~8.5.0'], $manifest['require']);
        $this->assertSame(
            ['psr-4' => ['VnrLabs\\Beehive\\PlatformContracts\\' => 'src/']],
            $manifest['autoload'],
        );
        $this->assertArrayHasKey('phpunit/phpunit', $manifest['require-dev']);
        $this->assertArrayNotHasKey('version', $manifest);
        $this->assertArrayNotHasKey('repositories', $manifest);
        $this->assertArrayNotHasKey('laravel', $manifest['extra'] ?? []);

        foreach (['README.md', 'CHANGELOG.md', 'LICENSE'] as $file) {
            $this->assertFileExists($root.'/'.$file);
        }
    }
}
