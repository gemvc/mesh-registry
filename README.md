# gemvc/mesh-registry

Authenticated service registration and verified discovery for GEMVC Mesh.

**0.1.0 is a Technical Preview.** It is not a production-scale capacity claim. The Registry stores verified service metadata. It does not proxy business requests, issue memberships, or replace `gemvc/mesh-identity`.

```bash
composer require gemvc/mesh-registry:^0.1
```

## Production requirements

- PHP `>= 8.2`
- `ext-openssl`
- `gemvc/mesh-contracts` `^0.4`
- `gemvc/mesh-identity` `^0.1.2`

`gemvc/mesh-http` `^0.2.0` is suggested and required only in development for optional HTTP adapter tests. Core `LocalRegistry` does not install mesh-http and does not require `ext-curl`.

| Document | Contents |
|---|---|
| [CHANGELOG.md](CHANGELOG.md) | Version history |
| [docs/RELEASE-0.1.0.md](docs/RELEASE-0.1.0.md) | Technical Preview release notes |
| [docs/INVARIANTS.md](docs/INVARIANTS.md) | Permanent architectural boundaries |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Control plane vs data plane |
| [docs/SECURITY.md](docs/SECURITY.md) | Trust, authorization, destination policy, tombstones |
| [docs/STORAGE.md](docs/STORAGE.md) | File store, cache, outage, tombstone retention |
| [docs/HTTP.md](docs/HTTP.md) | Optional authenticated HTTP adapter |
| [docs/DOCKER.md](docs/DOCKER.md) | Laboratory overlay |
| [examples/register-and-lookup.php](examples/register-and-lookup.php) | In-process registration and lookup |
| [examples/http-optional.php](examples/http-optional.php) | Optional mesh-http catalog bridge |

A node hosts Registry capabilities only when the package is installed, local configuration enables it, and membership authorizes `registry`. Effective capabilities remain installed ∩ enabled ∩ authorized.

Static routing in `gemvc/mesh-http` remains valid. Discovery is optional. After lookup, nodes invoke peers directly. The Registry is not on the ordinary business request path.

## Supported in 0.1.0

- Authenticated service registration
- Signed service metadata
- Verified service discovery
- Registration renewal and removal
- Multiple service instances
- Replaceable Registry storage (`RegistryStore`)
- Local verified metadata caching
- Transport-independent Registry core
- Optional HTTP integration (`gemvc/mesh-http` `^0.2.0`)
- Direct service-to-service communication after discovery
- Registry outage handling while a cached view remains within trust validity

## Limitations (Technical Preview)

- Single-host file storage (`FileRegistryStore`)
- No distributed Registry synchronization
- No distributed consensus
- No distributed replay storage
- No automatic key distribution
- No indefinite offline discovery
- Operators must provision locally trusted destination membership information
- Plain HTTP provides no confidentiality
- Fast Internal Trust remains deferred
- HTTP runtime-specific limitations of mesh-http remain applicable
- Tombstones persist only in the local store file; there is no TTL or replica set

Do not treat this package as a production-scale registry cluster.
