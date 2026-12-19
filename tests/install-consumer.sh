#!/bin/sh
set -eu

package_dir=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
consumer_dir=$(mktemp -d)
trap 'rm -rf -- "$consumer_dir"' EXIT
cd "$consumer_dir"

composer init --name=example/plain-php-consumer --require=vnrlabs/platform-contracts:@dev --no-interaction
composer config repositories.platform-contracts path "$package_dir"
composer config repositories.packagist.org false
composer install --no-dev --no-interaction --no-progress
php <<'PHP'
<?php

$loader = require 'vendor/autoload.php';
$installed = Composer\InstalledVersions::getInstalledPackages();
sort($installed);

if ($installed !== ['example/plain-php-consumer', 'vnrlabs/platform-contracts']) {
    throw new RuntimeException('Expected only the consumer and Platform Contracts in the installation.');
}

$paths = $loader->getPrefixesPsr4()['VnrLabs\\Beehive\\PlatformContracts\\'] ?? [];
$source = realpath(Composer\InstalledVersions::getInstallPath('vnrlabs/platform-contracts').'/src');
if ($source === false || array_map('realpath', $paths) !== [$source]) {
    throw new RuntimeException('Platform Contracts did not expose its src directory through PSR-4.');
}

echo "Standalone consumer installation and autoload verified.\n";
PHP

php -r 'require "vendor/autoload.php"; require $argv[1];' "$package_dir/examples/consumer-walkthrough.php"
printf '%s\n' 'Plain PHP walkthrough passed for request context, problems, permissions, and audits.'
