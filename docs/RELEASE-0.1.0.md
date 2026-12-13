# mesh-registry 0.1.0 — Technical Preview

This release is a Technical Preview. It is not a production-capacity claim.

Approved Registry candidate (core behavior): `557f4c211f9d11ab0bbffdeb02c0298351cd6838`.

## Highlights

- One shared Registry implementation for all Mesh transports
- Authenticated, member-signed registration and verified discovery
- Removal bound to one registration digest; identical removed bytes cannot be reused
- File-backed store with exclusive lock and persistent tombstones
- Cached discovery that does not replace destination membership assessment
- Optional HTTP surface via published `gemvc/mesh-http` `0.2.0`
- Direct peer invocation after lookup; the Registry is not a business proxy

## Dependencies

- PHP `>= 8.2`, `ext-openssl`
- `gemvc/mesh-contracts` `^0.4` (`0.4.0`)
- `gemvc/mesh-identity` `^0.1.2`
- Optional: `gemvc/mesh-http` `^0.2.0` (`0270605f1bb9ac322f28af4e0e370660e03ca402`)

No path repositories. No `dev-main` production requires. No mandatory mesh-http or `ext-curl`.

## Remaining limitations

- Single-host file storage
- No distributed Registry synchronization
- No distributed consensus
- No distributed replay storage
- No automatic key distribution
- No indefinite offline discovery
- Operators must provision locally trusted destination membership information
- Plain HTTP provides no confidentiality
- Fast Internal Trust remains deferred
- HTTP runtime-specific limitations remain applicable (see mesh-http 0.2.0)
- Tombstone retention is the local store file only

Install:

```bash
composer require gemvc/mesh-registry:0.1.0
```

Optional HTTP:

```bash
composer require gemvc/mesh-registry:0.1.0 gemvc/mesh-http:0.2.0
```
