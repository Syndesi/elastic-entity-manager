# Elastic Entity Manager

Library containing classes to make working with Elastic easier. Structure is kept close to
[neo4j-php/cypher-entity-manager](https://github.com/neo4j-php/cypher-entity-manager).

## Requirements

- PHP 8.1 or newer and the [`elasticsearch/elasticsearch`](https://github.com/elastic/elasticsearch-php) client.
- **Elasticsearch must allow inline painless scripts** (the default). Elasticsearch can only set a field to `null` in a
  partial document update, not delete it, so `merge()` removes properties which are `null` with a second, scripted
  update request. Clusters which disable inline scripts, e.g. with `script.allowed_types: stored` or
  `script.allowed_types: none`, are not supported: `merge()` fails for documents which contain `null` properties.

## Null properties

Properties which are `null` are never stored. `create()` skips them and `merge()` removes them from the stored document.
The removal is a separate request after the partial update, so it is not atomic with it.
