# Package footprint

Measured on the review workstation. Not a production capacity claim.

| Item | Value |
|---|---|
| `src/` | 132 KiB |
| Production Composer packages | `gemvc/mesh-contracts` 0.4.0, `gemvc/mesh-identity` 0.1.2 |
| Optional | `gemvc/mesh-http` 0.2.0 for HTTP adapters |
| PHP | >= 8.2, `ext-openssl` (HTTP adapter also needs `ext-curl` via mesh-http) |

In-process samples (n=30, PHP 8.5.6, same process, RSA already generated):

See `docs/validation/benchmark.json`. Cached lookup is sub-millisecond because the Registry is not contacted while the view is still valid.
