<?php /*

[ValkeySettings]
DatabaseConnectionConfiguration[]
DatabaseConnectionConfiguration[host]=localhost
DatabaseConnectionConfiguration[port]=6379
DatabaseConnectionConfiguration[connectTimeout]=2.5
DatabaseConnectionConfiguration[readTimeout]=2.0

# Commands templates may send, with the position of their key arguments:
# first = first argument is a key, all = every argument is a key,
# pairs = every other argument starting with the first (MSET), none = no key (PING).
# Command names are compared without regard to case. Any command not listed
# here is refused before a connection is opened. Commands acting on the whole
# server or running code (FLUSHALL, CONFIG, EVAL, KEYS, SCRIPT, ...) are left
# out on purpose. Add commands in settings/override/valkey.ini.append.php.
# Do not add commands whose keys are at other positions (BLPOP, ZUNIONSTORE,
# LMOVE, EVAL, OBJECT ...): no mode fits them, so with a KeyPrefix some of
# their keys would be sent without the prefix.
AllowedCommands[]
AllowedCommands[get]=first
AllowedCommands[set]=first
AllowedCommands[setex]=first
AllowedCommands[setnx]=first
AllowedCommands[getset]=first
AllowedCommands[append]=first
AllowedCommands[strlen]=first
AllowedCommands[incr]=first
AllowedCommands[incrby]=first
AllowedCommands[decr]=first
AllowedCommands[decrby]=first
AllowedCommands[expire]=first
AllowedCommands[pexpire]=first
AllowedCommands[ttl]=first
AllowedCommands[pttl]=first
AllowedCommands[persist]=first
AllowedCommands[type]=first
AllowedCommands[del]=all
AllowedCommands[unlink]=all
AllowedCommands[exists]=all
AllowedCommands[mget]=all
AllowedCommands[touch]=all
AllowedCommands[mset]=pairs
AllowedCommands[hget]=first
AllowedCommands[hset]=first
AllowedCommands[hsetnx]=first
AllowedCommands[hmget]=first
AllowedCommands[hmset]=first
AllowedCommands[hgetall]=first
AllowedCommands[hdel]=first
AllowedCommands[hexists]=first
AllowedCommands[hincrby]=first
AllowedCommands[hkeys]=first
AllowedCommands[hvals]=first
AllowedCommands[hlen]=first
AllowedCommands[lpush]=first
AllowedCommands[rpush]=first
AllowedCommands[lpop]=first
AllowedCommands[rpop]=first
AllowedCommands[lrange]=first
AllowedCommands[llen]=first
AllowedCommands[lindex]=first
AllowedCommands[lrem]=first
AllowedCommands[ltrim]=first
AllowedCommands[sadd]=first
AllowedCommands[srem]=first
AllowedCommands[smembers]=first
AllowedCommands[sismember]=first
AllowedCommands[scard]=first
AllowedCommands[zadd]=first
AllowedCommands[zrem]=first
AllowedCommands[zrange]=first
AllowedCommands[zrangebyscore]=first
AllowedCommands[zscore]=first
AllowedCommands[zcard]=first
AllowedCommands[zincrby]=first
AllowedCommands[zrevrange]=first
AllowedCommands[ping]=none
AllowedCommands[echo]=none
AllowedCommands[time]=none

# Prepended to every key argument (by the positions above) and to nothing else,
# so several sites can share one server. Empty: keys are sent unchanged.
KeyPrefix=

*/ ?>
