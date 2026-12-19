# Beehive Platform Contracts

`vnrlabs/platform-contracts` is the standalone Composer library for shared Beehive contracts. It provides request context, API problems, permission contributions, and audit contracts.

## Compatibility and integration

The package supports PHP 8.5.x and uses the `VnrLabs\Beehive\PlatformContracts\` namespace. It can be installed in a plain PHP project or a Laravel 13 host running PHP 8.5. It has no runtime dependency on Laravel or another Beehive package.

The public surface includes the contracts documented below. The package owns no application configuration, routes, grants, events, tables, or migrations. Host adapters implement its documented interfaces. There is no package data to migrate or retain during an upgrade. Release versions will come from Git tags.

## Exception localization

Contract validation exceptions carry stable keys in the `platform-contracts::exceptions.*` namespace. The package ships English in `lang/en/exceptions.php`. Plain PHP consumers can load that catalog and look up the entry by its key suffix. Laravel hosts register the package's `lang` directory as the `platform-contracts` translation namespace and resolve the key in their exception handler when preparing a user-facing message. Apply the host's error exposure policy before rendering any internal validation failure.

## Request correlation

Create a `RequestId` or `CorrelationId` from an opaque string and read it through its public readonly `value` property. Each value preserves the exact string supplied by the adapter. Foundation owns generation, inbound header validation, and trust checks. The values carry no authorization.

A host adapter implements `RequestContext` with `requestId(): ?RequestId` and `correlationId(): ?CorrelationId`. Consumers should handle missing IDs independently. A job can have correlation without an HTTP request ID.

```php
use VnrLabs\Beehive\PlatformContracts\RequestContext;

function correlationForLog(RequestContext $context): array
{
    $id = $context->correlationId();

    return $id === null ? [] : ['correlation_id' => $id->value];
}
```

## Install from this checkout

With PHP 8.5 and Composer available, run these commands in a separate Composer project's root. Replace the example path with the absolute path to this package directory.

```sh
composer config repositories.platform-contracts path /path/to/hello-beehive/packages/platform-contracts
composer require 'vnrlabs/platform-contracts:@dev'
php -r 'require "vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("vnrlabs/platform-contracts"), PHP_EOL;'
```

## Run the package checks

From this package directory, run:

```sh
composer validate --strict --no-check-lock
composer install
composer test
```

The suite checks the manifest and installs the package in a temporary plain PHP consumer. The consumer uses its own autoloader to run the [walkthrough](examples/consumer-walkthrough.php), which exercises request correlation, localized problem responses, permission contributions, and recorder substitution. The package test suite also validates both walkthrough responses against the shared schema.

To run only the walkthrough and installation check with PHP 8.5 and Composer, run `sh tests/install-consumer.sh` from this package directory. The consumer check uses a temporary directory and only the local package path. To use the reference repository's Docker runtime, run this from the repository root:

```sh
docker build -t hello-beehive-checks .
docker run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
    -v "$PWD:/var/www/html" -w /var/www/html/packages/platform-contracts \
    hello-beehive-checks sh -ec 'composer validate --strict --no-check-lock && composer install --no-interaction && composer test'
```

## API problems

Construct a `ProblemDetails` with a stable code such as `access.denied`. Its type URI is `urn:beehive:problem:access.denied`. Encode it with `json_encode($problem, JSON_THROW_ON_ERROR)` and send it as `application/problem+json`. Maintain stable codes and `namespace::file.key` translation keys across locales. Clients can translate these keys and use the server text if their catalog has no entry.

Pass only explicitly approved named scalar interpolation values. For example, construct `['max' => $policyLimit]` from a known policy limit. Omit sensitive detail, and keep raw request input, tokens, and private information out of both the text and parameter maps.

For validation, use `ProblemDetails::VALIDATION_FAILED` and supply `errors: ['title' => [new FieldError('required', 'Enter a title.', 'tasks::validation.required')]]`. Each field maps to a nonempty list to preserve multiple failures. Use safe field paths, readable messages, and approved named parameters. The [version 1 JSON Schema](schemas/problem-details.v1.json) describes the wire format. The PHP constructor derives `type` directly from `code`; consumers validating a payload from another implementation should also compare the URI with `urn:beehive:problem:` followed by the code.

## Permission contributions

Implement `PermissionContributor::permissions(): iterable` to yield immutable `PermissionDefinition` values. At package registration, pass the resolved publisher identity to `new PermissionDefinitionFactory($identity)`. Use `create('task', 'read', 'task-board::permissions.read')` to generate a key or `fromAbilityKey(TaskPermissions::READ, 'task-board::permissions.read')` to retain an existing package-owned key. An ungrouped ordinary definition has a null group key.

Yield `$factory->auditRead()` only when the publisher opts in to package-specific audit inspection. This marks the definition explicitly and uses the package's `<short-name>.audit.read` key. The factory supplies default translated label and group keys, which the publisher may override. Existing definitions constructed directly still default to an unknown publisher and an unmarked audit-read flag.

Pass registered contributors to `new PermissionCatalog($contributors)`, or pass a closure that returns the current contributors on every discovery. `discover()` returns a sorted map keyed by ability and rejects invalid definitions and duplicate keys before returning any results. `auditReadPermissions()` validates the full catalogue and returns only definitions whose publisher explicitly opted in. An ordinary permission with an audit-shaped key remains an ordinary permission.

## Audit field changes

Use `FieldValue::absent()` for a missing field and `FieldValue::present(null)` for an explicit null. Present values accept JSON scalars and nested PHP arrays. Lists preserve order, and associative maps compare by key and value. Objects, resources, invalid JSON values, and cyclic data are rejected.

`FieldChangeCollection` is iterable, countable, and JSON serializable. It serializes as a list of records containing `field`, `before`, `after`, and `masked`. Each side has a `present` flag and includes `value` only when present. Both sides absent, duplicate fields, and equal unmasked values are invalid.

The publisher owns field selection, comparisons of original values, and masking. For example, allow only the email field in a contact change and exclude all password hashes. When two approved emails differ, pass `new FieldChange('email', FieldValue::present('[masked]'), FieldValue::present('[masked]'), masked: true)`. Neither original email enters the audit contract. An unchanged email produces no record.

## Package identity

Use `PackageIdentityResolver::fromManifest($path)` at registration to read the publisher's own Composer manifest. The returned `PackageIdentity` holds the immutable `fullName` and `shortName`. For a host without a manifest, pass its trusted Composer-style name to `new PackageIdentity($name)`. Missing or invalid manifests and names raise localized argument errors.

Reuse the resolved identity when constructing an `AuditEntryFactory`. The factory also accepts a trusted name string or direct manifest registration through `AuditEntryFactory::fromManifest()`.

## Audit entries

Bind an `AuditEntryFactory` once per publishing package with its own Composer manifest. A standalone application can pass an explicit trusted Composer-style identity to the constructor. The factory resolves a fresh `AuditContext` at each `create()` call. Use trusted context to supply the actual actor, effective actor, request and correlation IDs, and opaque operation and tenant IDs. Missing context stays null and the factory defaults the timestamp to current UTC time. A trusted caller can pass its pre-captured audit context to `create()` to share attribution with an associated operation.

```php
$audits = AuditEntryFactory::fromManifest(
    __DIR__.'/../composer.json',
    context: fn (): AuditContext => $trustedContext->auditSnapshot(),
    recorder: fn (): ?AuditRecorder => $hostRecorder,
);

$audits->create('role.created', 'role', '42')
    ->withChanges($changes)
    ->withMetadata(['source' => 'admin_portal'])
    ->record();
```

Use a stable lowercase `resource.action` event, an opaque subject ID, and safe JSON-compatible metadata. The fluent overrides accept trusted actors and operation IDs, including null to clear a value. An effective actor requires a known actual actor. `build()` creates detached immutable data without resolving a recorder. `record()` resolves the host-selected recorder for each call and propagates failures. Choose an adapter that shares the caller's connection and transaction when the mutation and audit must commit together.

Existing callers can still construct `AuditEntry` directly. Its new trailing `packageName` and `effectiveActor` arguments default to null. For new publishers, the factory attributes the package automatically.

## Principal context

`PrincipalContext::principal()` returns one authenticated `PrincipalUser` or null. The trusted integration supplies a canonical `ActorReference` and verified scheme, issuer and subject. The issuer and subject must be considered together; account linking belongs to Identity. Claim values are immutable scalars with explicit source provenance. `claims($name)` returns all entries in order, or an empty list. `claim($name)` returns the first entry or null. `withEnrichment()` adds claims under an approved source's own namespace without replacing existing claims. Authentication, allow-listing, and authorization remain responsibilities of the trusted application integration.

## Structured domain failures

Domain exceptions may implement `DescribesFailure::failureInformation()` to expose a stable code, namespaced translation keys and explicitly approved scalar parameters with `FailureInformation`. Keep the diagnostic message and cause on the exception. The integration selects HTTP status and decides which parameters and text may be rendered.
