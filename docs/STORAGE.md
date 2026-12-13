# Storage and cache

## RegistryStore

| Implementation | Persistence | Concurrency | Restart |
|---|---|---|---|
| `InMemoryRegistryStore` | Process memory | Single PHP process | Lost |
| `FileRegistryStore` | JSON file with `flock` | One host, exclusive lock | Survives process restart |

There is no Redis, SQL, Consul, or etcd dependency. Multi-instance Registry nodes do not share state unless they share the same file, which is a local operator choice and not distributed consensus.

Atomicity is “lock, read, mutate, write”. A crash during write can leave a truncated file; the next load treats invalid JSON as a failure (not silent empty) except a missing/empty file which is an empty registry.

## VerifiedServiceCache

`InMemoryVerifiedServiceCache` and `FileVerifiedServiceCache` store already-verified views with a TTL. They are not cryptographic proof stores. Expired entries are deleted and not trusted.

`CachedRegistryReader`:

- On success, replaces the cache.
- On `TransportException`, returns a still-valid cache entry.
- On `TransportException` with no valid cache, fails closed.
- On `NoSuitableInstanceException`, forgets the cache entry.

## Outage behavior

Direct mesh-http calls do not go through the Registry. After discovery, business traffic stays node-to-node for as long as cached metadata and membership/revocation freshness remain valid. This package does not claim indefinite offline operation.
