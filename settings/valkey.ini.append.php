<?php /*

[ValkeySettings]
# Connection (1.0.7, sevenxValkeyConnection): the one connection layer of the
# operator and of sevenx_valkey_cache. Setting Host, Seeds or Mode switches the
# operator to it; DatabaseConnectionConfiguration below stays the fallback.
#
# single: one server (Host, Port, Database), optional read replica (ReadHost,
# ReadPort). cluster: RedisCluster on the Seeds[] (host:port; for ElastiCache
# Serverless the one endpoint); Database is ignored there.
#Mode=single
#Host=127.0.0.1
#Port=6379
#Database=0
#Seeds[]
#Seeds[]=my-cache.serverless.euc1.cache.amazonaws.com:6379
#ReadHost=
#ReadPort=6379
#Persistent=disabled
# TLS=enabled connects with tls:// and the system CA store, or TLSCAFile.
#TLS=disabled
#TLSCAFile=
# ACL user and password. The password is never written here: PasswordEnvVar
# names an environment variable, PasswordSecret a secret of the kernel's secret
# store (env:<VAR> or a stored secret).
#Username=
#PasswordEnvVar=
#PasswordSecret=
# Seconds
#ConnectTimeout=1.0
#ReadTimeout=1.0
DatabaseConnectionConfiguration[]
DatabaseConnectionConfiguration[host]=localhost
DatabaseConnectionConfiguration[port]=6379
DatabaseConnectionConfiguration[connectTimeout]=2.5
DatabaseConnectionConfiguration[readTimeout]=2.0

# Commands templates may send, with the position of their key arguments:
# first = first argument is a key, all = every argument is a key,
# pairs = every other argument starting with the first (MSET), none = no key (PING).
# Command names are compared without regard to case. Any command not listed
# here is refused before a connection is opened, and an error naming only the
# command (never its arguments) is written to the debug log; the page itself
# shows nothing.
#
# Commands acting on the whole server, on other databases or running code are
# left out on purpose: FLUSHALL, FLUSHDB, CONFIG, EVAL, EVALSHA, FCALL,
# FUNCTION, SCRIPT, KEYS, SCAN, MODULE, SHUTDOWN, DEBUG, ACL, CLIENT, SELECT,
# REPLICAOF, MIGRATE, SORT ... Do not add them.
#
# Do not add commands whose keys are at other positions (BLPOP, ZUNIONSTORE,
# LMOVE, SINTERSTORE, RENAME, OBJECT ...): no mode fits them, so with a
# KeyPrefix some of their keys would be sent without the prefix.
#
# Change the list in settings/override/valkey.ini.append.php, never here:
#   add a command:          AllowedCommands[sinter]=all
#   take a default out:     AllowedCommands[del]=
#     (an empty or unknown mode counts as not allowed)
#   replace the whole list: start with the line AllowedCommands[] and then
#     list only the commands the installation uses.
# Clear the INI cache after a change (php bin/php/ezcache.php --clear-tag=ini).
AllowedCommands[]
#
# --- Strings ---
# get: read the value of a key
AllowedCommands[get]=first
# set: write a value (options EX, PX, NX, XX, KEEPTTL, GET are passed through)
AllowedCommands[set]=first
# setex: write a value with an expiry in seconds
AllowedCommands[setex]=first
# setnx: write a value only if the key does not exist
AllowedCommands[setnx]=first
# getset: write a value and return the old one
AllowedCommands[getset]=first
# append: append text to the value
AllowedCommands[append]=first
# strlen: length of the value
AllowedCommands[strlen]=first
# incr: add 1 to a counter
AllowedCommands[incr]=first
# incrby: add a whole number to a counter
AllowedCommands[incrby]=first
# decr: subtract 1 from a counter
AllowedCommands[decr]=first
# decrby: subtract a whole number from a counter
AllowedCommands[decrby]=first
#
# --- Expiry and key information ---
# expire: set the time to live in seconds
AllowedCommands[expire]=first
# pexpire: set the time to live in milliseconds
AllowedCommands[pexpire]=first
# ttl: remaining time to live in seconds
AllowedCommands[ttl]=first
# pttl: remaining time to live in milliseconds
AllowedCommands[pttl]=first
# persist: remove the time to live
AllowedCommands[persist]=first
# type: type of the value (string, hash, list, set, zset)
AllowedCommands[type]=first
#
# --- Commands on several keys ---
# del: delete keys
AllowedCommands[del]=all
# unlink: delete keys, freeing memory in the background
AllowedCommands[unlink]=all
# exists: count how many of the keys exist
AllowedCommands[exists]=all
# mget: read several values
AllowedCommands[mget]=all
# touch: mark keys as used
AllowedCommands[touch]=all
# mset: write several values: key, value, key, value, ...
AllowedCommands[mset]=pairs
#
# --- Hashes ---
# hget: read one field
AllowedCommands[hget]=first
# hset: write fields: key, field, value, field, value, ...
AllowedCommands[hset]=first
# hsetnx: write a field only if it does not exist
AllowedCommands[hsetnx]=first
# hmget: read several fields
AllowedCommands[hmget]=first
# hmset: write several fields (older spelling of hset)
AllowedCommands[hmset]=first
# hgetall: read all fields and values
AllowedCommands[hgetall]=first
# hdel: delete fields
AllowedCommands[hdel]=first
# hexists: whether a field exists
AllowedCommands[hexists]=first
# hincrby: add a whole number to a field
AllowedCommands[hincrby]=first
# hkeys: all field names
AllowedCommands[hkeys]=first
# hvals: all field values
AllowedCommands[hvals]=first
# hlen: number of fields
AllowedCommands[hlen]=first
#
# --- Lists ---
# lpush: add values at the head
AllowedCommands[lpush]=first
# rpush: add values at the tail
AllowedCommands[rpush]=first
# lpop: take values from the head
AllowedCommands[lpop]=first
# rpop: take values from the tail
AllowedCommands[rpop]=first
# lrange: read a range of values
AllowedCommands[lrange]=first
# llen: length of the list
AllowedCommands[llen]=first
# lindex: read the value at a position
AllowedCommands[lindex]=first
# lrem: remove values equal to a given one
AllowedCommands[lrem]=first
# ltrim: keep only a range of values
AllowedCommands[ltrim]=first
#
# --- Sets ---
# sadd: add members
AllowedCommands[sadd]=first
# srem: remove members
AllowedCommands[srem]=first
# smembers: all members
AllowedCommands[smembers]=first
# sismember: whether a value is a member
AllowedCommands[sismember]=first
# scard: number of members
AllowedCommands[scard]=first
#
# --- Sorted sets ---
# zadd: add members with scores
AllowedCommands[zadd]=first
# zrem: remove members
AllowedCommands[zrem]=first
# zrange: read a range by rank (BYSCORE, BYLEX, REV, LIMIT, WITHSCORES are passed through)
AllowedCommands[zrange]=first
# zrangebyscore: read a range by score
AllowedCommands[zrangebyscore]=first
# zscore: score of a member
AllowedCommands[zscore]=first
# zcard: number of members
AllowedCommands[zcard]=first
# zincrby: add to the score of a member
AllowedCommands[zincrby]=first
# zrevrange: read a range by rank, highest score first
AllowedCommands[zrevrange]=first
#
# --- Connection checks, no key ---
# ping: check the connection; answers PONG or echoes its argument
AllowedCommands[ping]=none
# echo: answers its argument
AllowedCommands[echo]=none
# time: server time as seconds and microseconds
AllowedCommands[time]=none

# Prepended to every key argument (by the positions above) and to nothing else,
# so several sites can share one server: set one distinct value per
# installation, for example KeyPrefix=mysite: . Empty (the default): keys are
# sent unchanged, so existing keys stay reachable. Setting a prefix on a site
# that already stores data makes the old, unprefixed keys unreachable from
# templates; they are not renamed.
KeyPrefix=

*/ ?>
