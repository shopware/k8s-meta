# k8s-meta

Symfony bundle that configures a Shopware shop for the [Shopware Operator](https://github.com/shopware/shopware-operator).

It supports Shopware 6.6 and 6.7. The configuration that matches the installed Shopware version is applied automatically.

## What it does

The bundle prepends default configuration, so a shop needs no operator-specific config files in its project:

- S3 filesystems for private and public files, the CDN URL and the Elasticsearch/OpenSearch index settings
- Redis for the app cache and sessions
- HTTP cache with Varnish or Fastly reverse proxy
- Messenger `async` transport, configured through `MESSENGER_TRANSPORT_DSN`. The operator sets it for Redis and SQS. Without it, the Shopware core default `doctrine://default?auto_setup=false` applies
- JSON logging to stderr in `prod`
- Disabled admin worker, runtime extension management and usage data dispatch (and collection on Shopware 6.7)

All defaults are driven by environment variables, which the operator sets (for example `K8S_FILESYSTEM_*`, `K8S_CACHE_*` and `MESSENGER_TRANSPORT_DSN`). The bundle's configuration is applied after the project's own `config/packages/`, so a project cannot override it. Only the environment variables change the behavior. A project can still define its own defaults for these environment variables.

### SQS transport

When `MESSENGER_TRANSPORT_DSN` points to SQS, the bundle decorates the SQS transport factory and enforces these options. They cannot be changed through the transport options:

| Option | Value |
|:---|:---|
| `wait_time` | `0` (short polling, see [symfony/symfony#50342](https://github.com/symfony/symfony/issues/50342)) |
| `poll_timeout` | `null` |
| `auto_setup` | `false` (the platform provisions the queues) |

`visibility_timeout` is set from `MESSENGER_SQS_VISIBILITY_TIMEOUT` in seconds. Without it, the visibility timeout of the queue applies. It must be longer than the slowest message handler, otherwise another worker receives the message while it is still handled. With the worker `--keepalive` option (Symfony 7.2 and later), it only has to be longer than the keepalive interval, because the worker extends it while the handler runs.

`MESSENGER_SQS_ACCESS_KEY_ID` and `MESSENGER_SQS_SECRET_ACCESS_KEY` are passed as the `access_key` and `secret_key` options when both are set, so the credentials need no URL encoding. Credentials in the DSN take precedence. Without either, the default AWS credential chain applies.

Parameters in the DSN query take precedence over these options, so a DSN containing for example `wait_time` or `visibility_timeout` overrides them.

The Redis-only `consumer` option is removed, so a Redis transport option set by the project does not break SQS.

### Redis transport

The bundle decorates the Redis transport factory and gives every Redis transport the consumer name `MESSENGER_CONSUMER_NAME` (default `shopware-worker`), unless the transport sets its own `consumer` option. The `async` transport itself has no transport options, so `MESSENGER_TRANSPORT_DSN` can also point to Doctrine or any other transport.

### Dead letter queue

Messages that SQS moves to a dead letter queue (redrive policy, e.g. after a worker crash) are invisible to Symfony. To make them visible and retryable in the shop, point `MESSENGER_TRANSPORT_DEAD_LETTER_DSN` to the dead letter queue. The bundle defines it as the transport `dead_letter`. Without the variable it is an empty in-memory transport.

```bash
bin/console k8s:dead-letter:drain
```

The command moves the messages from `dead_letter` to the failure transport (`failed`) and marks them as sent by `async`. Afterwards they work with `messenger:failed:show` and `messenger:failed:retry`. It works with every transport type. Options:

| Option | Default | Description |
|:---|:---|:---|
| `--dead-letter` | `dead_letter` | Transport to drain |
| `--failure` | `failed` | Transport to move the messages to, it must support sending |
| `--original` | `async` | Transport the messages are retried on |
| `--limit` | `100` | Maximum number of messages per run, `0` for no limit |

Do not run `messenger:consume dead_letter`, it would pass the messages to their handlers again. Messages that cannot be decoded are reported and skipped. The transport itself decides what happens to them, the SQS transport rejects them.

## Installation

```bash
composer require shopware/k8s-meta
```

Symfony Flex registers `Shopware\K8sMeta\K8sMetaBundle` in `config/bundles.php` through the [recipe](https://github.com/shopware/recipes/tree/main/shopware/k8s-meta).

### Upgrading from 1.x and 2.x

Earlier versions copied `config/packages/operator.yaml`, `config/packages/prod/monolog.yaml` and, in 1.x, `config/packages/trusted_env.yaml` into the project. From 3.0 the bundle provides this configuration. After updating:

1. Make sure `Shopware\K8sMeta\K8sMetaBundle::class => ['all' => true]` is in `config/bundles.php`.
2. Delete the copied files. They override the bundle defaults and are no longer updated.

## Development

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
