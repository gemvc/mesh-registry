# gemvc/mesh-registry

Authenticated service registration and verified discovery for GEMVC Mesh. PHP `>= 8.2`, `gemvc/mesh-contracts` `^0.4`, `gemvc/mesh-identity` `^0.1.2`. `gemvc/mesh-http` `^0.1.0` is optional and only required for the HTTP adapter.

**0.1.0 is a Technical Preview.** The Registry stores verified service metadata. It does not proxy business requests, issue memberships, or replace mesh-identity.

| Document | Contents |
|---|---|
| [docs/INVARIANTS.md](docs/INVARIANTS.md) | Permanent architectural boundaries |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Capability model, control plane vs data plane |
| [docs/SECURITY.md](docs/SECURITY.md) | Trust bootstrap, authorization, destination policy |
| [docs/STORAGE.md](docs/STORAGE.md) | In-memory and file stores, cache, outage behavior |
| [docs/HTTP.md](docs/HTTP.md) | Authenticated HTTP adapter |
| [docs/DOCKER.md](docs/DOCKER.md) | Lab overlay on gemvc-mesh-lab |
| [examples/register-and-lookup.php](examples/register-and-lookup.php) | In-process registration and lookup |

```bash
composer require gemvc/mesh-registry:^0.1
```

Install from Packagist after a separate owner-approved release. This tree is a local review candidate until then.

A node hosts Registry capabilities only when the package is installed, local configuration enables it, and membership authorizes `registry`. Effective capabilities remain installed ∩ enabled ∩ authorized.

Static routing in `gemvc/mesh-http` remains valid. Discovery is optional.
