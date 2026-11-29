# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased
### Changed
- Removed the CodeClimate coverage reporting: the `test-unit-coverage` CI job and, where present, the README badges.
- Dropped support for PHP 8.2 and older, PHP 8.3 is the new minimum version.
- Updated GitHub Actions: the feature tests run against service containers of their databases (the `.env` hostnames are overridden with `localhost`), newer action versions, static analysis runs on PHP 8.5, `--ignore-platform-req=php` is no longer used.
- Properties which are `null` are no longer stored: `merge()` removes the field from the document's `_source` with a second, scripted update request (the partial document update still deep-merges objects). **New hard requirement:** Elasticsearch must allow inline painless scripts, which is the default; clusters which disable them are not supported, `create()` and the upsert of `merge()` skip them. Previously they stayed in `_source` as explicit `null` values.
- `EntityManager::getClient()` and `EntityManagerInterface::getClient()` now return `Elastic\Elasticsearch\ClientInterface` instead of the final `Client`, so the client can be mocked in downstream tests. Code which calls endpoint methods like `search()` on the returned value needs to keep its own typed `Client` reference.
- The element's index is validated once per queue entry; an element without index throws `ElasticEntityManagerException`.
- Added `#[\Override]` to implementing methods and fixed code style, as required by the updated Psalm and PHP-CS-Fixer.
- Added PHP 8.5 to the CI test matrix.
- Made library compatible with PHP 8.4, closes #1.
- Refactor GitHub Actions, related to #1.
- Update dev dependencies, related to #1.
- Remove dev dependencies `roave/no-leaks` and `boesing/psalm-plugin-stringf` due to conflict with newer PHP versions,
  related to #1.
