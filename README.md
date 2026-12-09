## 7x Valkey Solution for eZ Publish

sevenx_valkey is an extension that allows the integration of the Redis Compatible Databases like Valkey, Redis, DragonflyDB to be accessed in your eZ Publish Templates and Modules.

Version: 1.0.6

![7x-Valkey-Now-Available-2024-09](https://github.com/user-attachments/assets/fe1da3c1-d413-4c73-9e09-537ca628a9a0)

## About Valkey

Valkey is an open source key-value data store that supports a variety of workloads such as caching, and message queues. Valkey GLIDE is one of the official client libraries for Valkey and it supports all Valkey commands. GLIDE supports Valkey 7.2 and above, and Redis open source 6.2, 7.0, and 7.2.

From: [https://valkey.io/](https://valkey.io/)

## php-redis php extension

A PHP extension for Redis and other compatible key / value store databases.

This software is required and must be installed before using this solution.

From: [https://github.com/phpredis/phpredis](https://github.com/phpredis/phpredis)

## Use Cases

Here are some common use cases:

    Session Storage.
    Caching.
    Real-time Recommendations.
    Leaderboards and Counting.
    User Profiles and Preferences.
    Queueing Systems.
    IoT and Time-Series Data.
    Configuration Management.


## Requirements

- php-redis (ext-redis) 6.0 or newer. Older versions are not supported; the operator logs an error and returns nothing.
- A Valkey, Redis or compatible server reachable from the web server.

## Installation

Version 1.0.6. Follow these steps to add the sevenx_valkey template operator extension to your eZ publish installation:

  1) Extract the archive into the extension/ directory (or install it with Composer).

  2) Edit site.ini.append.php in settings/override/. Add the following to the file:

       [ExtensionSettings]
       ActiveExtensions[]=sevenx_valkey

     If you already have the [ExtensionSettings] block, just add the second line.

  3) Manual installs only: regenerate the extension autoloads from the installation root.

       php bin/php/ezpgenerateautoloads.php -e

     Composer installs use the classmap and need no extra step.

  4) Review the settings (see Configuration). The defaults connect to localhost:6379. Do not edit the file in the extension; put local changes in settings/override/valkey.ini.append.php.

  5) Clear all caches.

## Configuration

The defaults live in extension/sevenx_valkey/settings/valkey.ini.append.php, group `[ValkeySettings]`. Local changes go in settings/override/valkey.ini.append.php (or a siteaccess override), never in the extension itself, so that updates do not overwrite them. Clear the caches after every change.

### Connection

    [ValkeySettings]
    DatabaseConnectionConfiguration[host]=localhost
    DatabaseConnectionConfiguration[port]=6379
    DatabaseConnectionConfiguration[connectTimeout]=2.5
    DatabaseConnectionConfiguration[readTimeout]=2.0

The keys are passed to php-redis as connection options. `port` is read as an integer, `connectTimeout` and `readTimeout` as seconds (float). One connection is shared by all operator calls of a request. If the connection cannot be made, an error is written to the debug log once and the remaining calls of that request do nothing, without waiting for the connect timeout again.

### Allowed commands

Templates can only send commands listed in `AllowedCommands`. A command that is not listed is refused before any connection is opened, and an error is written to the debug log. Command names are compared without regard to case.

    AllowedCommands[<command>]=first|all|pairs|none

The value says where the command's key arguments are, which matters for the key prefix:

- `first`: the first argument is a key (GET, SET, HGET, LPUSH, ...).
- `all`: every argument is a key (DEL, EXISTS, MGET, ...).
- `pairs`: every other argument starting with the first is a key (MSET).
- `none`: no argument is a key (PING, ECHO, TIME).

An entry with any other value counts as not allowed. The default list (strings, hashes, lists, sets, sorted sets, expiry and a few server-independent commands) is in settings/valkey.ini.append.php. Commands that act on the whole server or run code (FLUSHALL, CONFIG, EVAL, KEYS, SCRIPT, ...) are left out on purpose.

Limitation: commands whose key arguments are not at the positions first, all or pairs, for example BLPOP, ZUNIONSTORE, LMOVE, EVAL or the OBJECT subcommands, cannot be expressed and are therefore not in the default list. Do not add them yourself: with a `KeyPrefix` some of their keys would be sent without the prefix.

### Key prefix

    KeyPrefix=

`KeyPrefix` is empty by default, so keys are sent unchanged. When set, it is prepended to the key arguments of every command, chosen by the position given in `AllowedCommands`, and to nothing else. On a server shared by several installations, set one distinct prefix per installation.

## Usage

Call the operator as `valkey( command, arguments, output )`:

- `command`: the command name, which must be allowed.
- `arguments`: a string or an array of arguments. They are sent as positional strings, in order.
- `output`: optional boolean, default `true`. With `false` the operator sends the command and leaves the template value untouched.

    {valkey('set', array( 'testkey', 'Greetings from 7x Valkey!' ))}

    {valkey('get', array( 'testkey' ))}

    {valkey('set', array( 'testkey', 'again' ), false())}

### Return values

- `get` of a missing key returns `false`. That is an answer, not an error.
- With output on, the operator returns the answer of the server. A status reply such as the one of `set` is returned by php-redis as `true`, which a template prints as `1`; a missing key gives `false`. Pass `false` as third parameter to leave the template value untouched and print nothing.
- If the server answers with an error (for example `incr` on a key holding text), the operator returns `false`, like for a missing key, and writes an error to the debug log naming the command and the error code (such as `ERR` or `WRONGTYPE`). A missing key is not logged.
- If the server is down or the connection fails during the command, the operator returns nothing (with output on, the value is null) and writes an error to the debug log.
- Parameters must be strings, numbers, booleans or null. If an array or an object is passed as a parameter (or inside the parameter list), nothing is sent, the operator returns `false` and writes an error to the debug log.
- The log names only the command, never its arguments or values.

## Upgrading from 1.0.5

- Breaking: only commands in `AllowedCommands` are accepted now. Everything else is refused. If your templates use a command outside the default list, add it in settings/override/valkey.ini.append.php, for example:

      [ValkeySettings]
      AllowedCommands[sinter]=all
      AllowedCommands[hscan]=first

- php-redis 5 is no longer supported; install php-redis 6.0 or newer.
- New setting `DatabaseConnectionConfiguration[readTimeout]` (default 2.0 seconds).
- New setting `KeyPrefix`; it is empty by default, so existing keys keep their names.
- Settings are in settings/valkey.ini.append.php of the extension; keep local values in an override file.

## License

This file may be distributed and/or modified under the terms of the "GNU
General Public License" version 2 as published by the Free Software Foundation

This file is provided AS IS with NO WARRANTY OF ANY KIND, INCLUDING THE
WARRANTY OF DESIGN, MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE.

The "GNU General Public License" (GPL) is available at
[http://www.gnu.org/copyleft/gpl.html](http://www.gnu.org/copyleft/gpl.html).

**Official status:** Officially Supported for Exponential 6.
