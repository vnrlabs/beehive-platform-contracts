# Changelog

## Unreleased

- Added the standalone Composer package skeleton for PHP 8.5, with manifest validation and a plain PHP consumer installation check.
- Added immutable request and correlation IDs and a framework-neutral read-only request context.
- Added immutable, JSON-serializable Problem Details with translation fields and separate request and correlation IDs.
- Added translatable field error lists and the Problem Details v1 JSON Schema.
- Added immutable permission definitions and a permission contributor interface.
- Added immutable audit field changes with explicit presence and masked-change support.
- Added immutable audit entries and actor references with separate operation, request, and correlation IDs.
- Added the append-only audit recorder interface.
- Added a standalone consumer walkthrough for all four contract groups.
- Replaced contract validation exception text with stable translation keys and an English locale catalog.
- Added a framework-neutral authenticated principal and ordered claims contract.
- Added framework-neutral structured failure metadata for domain exceptions.
