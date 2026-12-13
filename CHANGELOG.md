# Changelog

## 0.1.0 — Technical Preview

Approved core behavior: `557f4c211f9d11ab0bbffdeb02c0298351cd6838`.

Initial authenticated Registry implementation.

### Added

- Transport-independent `LocalRegistry` (`RegistryWriter` / `RegistryReader`)
- Signed definition and instance registration, renewal, and removal
- Registration-state-bound removal (`registration_digest`)
- Local reuse tombstones for identical removed registration bytes
- `InMemoryRegistryStore` and exclusive-locked `FileRegistryStore`
- `CachedRegistryReader` with fail-closed outage behavior
- Optional HTTP adapter (`HttpRegistryClient`, `RegistryHttpFacade`, `DiscoveredPeerCatalog`)

### Dependencies

- PHP `>= 8.2`, `ext-openssl`
- `gemvc/mesh-contracts` `^0.4`
- `gemvc/mesh-identity` `^0.1.2`
- Optional `gemvc/mesh-http` `^0.2.0` (suggest / require-dev)

No GEMVC framework production dependency. No circular package dependency.
