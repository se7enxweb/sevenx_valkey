# Changelog

All notable changes to sevenx_valkey. Versions follow the release tags (`v1.0.6` and so on).

## 1.0.8 (2026-12-16)

### Added

- `sevenxValkeyConnection::openWith( $settings, $role )`: a connection for settings that do not come from eZINI, for a
  consumer that cannot read settings while settings are loaded (sevenx_valkey_cache's INI cache in cluster mode, from
  `EXP_INI__valkey__ValkeySettings__...` environment variables). Redmine #16915.

## 1.0.7 (2026-12-16)

### Added

- `sevenxValkeyConnection`, the one connection layer of the operator and of sevenx_valkey_cache: one server with an
  optional read replica, or cluster mode (`RedisCluster`) on seed nodes; TLS with the system CA store or `TLSCAFile`;
  an ACL user (`Username`); the password from an environment variable (`PasswordEnvVar`) or the kernel's secret store
  (`PasswordSecret`), never from an INI value. Works with ElastiCache Serverless for Valkey. After a failed connect the
  role stays down for the request and the error is logged once with the address and without the password.
- New `valkey.ini [ValkeySettings]` keys: `Mode`, `Host`, `Port`, `Database`, `Seeds[]`, `ReadHost`, `ReadPort`,
  `Persistent`, `TLS`, `TLSCAFile`, `Username`, `PasswordEnvVar`, `PasswordSecret`, `ConnectTimeout`, `ReadTimeout`.

### Changed

- The `valkey` operator uses the connection layer when `Host`, `Seeds` or `Mode` is set; without them it connects
  with `DatabaseConnectionConfiguration` as before. The earlier keys (`DatabaseConnectionConfiguration`,
  `valkeycache.ini [ValkeyCacheSettings] Host/Port/...`) are read as a fallback with a deprecation notice.

Redmine #16915.

## 1.0.6 (2026-12-09)

Upgrade notes: README, section "Upgrading from 1.0.5".

### Fixed

- The `valkey` operator never turns a page white any more:
  - php-redis 10 and newer is recognized. The version check compared `phpversion('redis') >= 6` as text, so `"10.0.0"` counted as older than 6. It now uses `version_compare()`.
  - Commands without parameters (`{valkey('ping')}`) no longer end in a fatal `TypeError`. Parameters may be none, a single value, a list or a hash (passed by position); arrays or objects inside them are refused and logged.
  - An unreachable server, a dropped connection or an error reply no longer throws out of the template. The operator returns nothing, logs once, and does not try to connect again within the same request.
- Error replies of the server (`ERR`, `WRONGTYPE`, ...) are logged by their code only; a missing key is not an error.
- The name of a refused or failing command is written to the debug log as printable text only, at most 40 characters; arguments and values are never logged.
- `ezinfo.php` class name, metadata and docblocks.

### Added

- `[ValkeySettings] AllowedCommands[]` in valkey.ini: templates may only send the 60 listed commands (strings, hashes, lists, sets, sorted sets, expiry, `ping`/`echo`/`time`). Names are compared without regard to case. Server-wide and scripting commands (`FLUSHALL`, `FLUSHDB`, `CONFIG`, `EVAL`, `KEYS`, `SCAN`, `SCRIPT`, `MODULE`, ...) are refused before a connection is opened. Every default entry is described in the settings file.
- `[ValkeySettings] KeyPrefix`: optional prefix for the key arguments of the allowed commands, so several installations can share one server. Empty by default.
- `DatabaseConnectionConfiguration[readTimeout]` (default 2.0 seconds); INI values are cast to int and float.
- One connection per request instead of one per operator call.
- Composer `classmap` autoload for the extension classes.
- Kernel-free PHPUnit suite with a php-redis fake, and an integration test against a real Valkey server (CI job with `valkey/valkey:8`).

### Changed

- Behavior change: a command that is not in `AllowedCommands` is refused. Sites that use other commands add them in `settings/override/valkey.ini.append.php`.
- php-redis 6.0 or newer is required (`ext-redis >= 6.0` in composer.json); the php-redis 5 code path is removed. PHP 8.0 or newer.

### Not in this release

TLS, user and password authentication, cluster mode and a connection layer shared with `sevenx_valkey_cache` are proposed separately (se7enxweb/exponential#507).

## 1.0.5 (2026-12-03)

- Official status Supported.

## 1.0.4 (2026-12-02)

- Composer type `exponential-extension`.

## 1.0.3 (2026-10-29)

- One copyright notice, Exponential Foundation and 7x; CI through the shared extension workflow.

## 1.0.2 (2024-09-01)

- Optional `function_output` parameter to suppress the returned value.

## 1.0.1 (2024-09-01)

- First tagged release of the `valkey` template operator.
