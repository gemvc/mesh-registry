# Security

## Trust bootstrap

Each node still needs:

- Network id and issuer public key
- Local membership (signed by the issuer)
- Local member private key (never published)
- One or more Registry bootstrap URLs

The Registry authenticates callers with mesh-identity workload proofs (HTTP adapter) *and* verifies member signatures on registration documents. Anonymous registration is rejected.

## Authorization

A member may register only its own `serviceId` and `instanceId`. Advertising HTTP requires authorized `synchronous_communication`. Message and event transports require the corresponding authorized capabilities. A signed manifest does not grant extra privileges.

Discovery responses contain definition and instance metadata. They do not contain private keys.

## Destination policy

`AdvertisedDestinationPolicy` validates advertised URLs locally (scheme, host, no application path, optional host suffixes). Invocation still uses mesh-http `DestinationGuard` against local `TransportPolicy`. Plain HTTP is optional and explicit. Docker names such as `inventory` remain valid when suffixes are empty. A malicious registration cannot turn mesh-http into an open proxy.

Cached `ServiceView` rows are not a substitute for membership assessment. `LocalRegistry::lookup` re-checks membership, revocation freshness, and validity windows. mesh-http `DestinationTrust` assesses expected destination membership before request bytes are sent. `HttpResponseVerifier` still assesses the responder after receive. `CachedRegistryReader` only applies metadata TTL (`min(cache TTL, definition notAfter, instance notAfter)`). The cache does not authorize communication.

A removal statement is bound to the SHA-256 digest of the stored instance registration document. After removal, those exact payload bytes cannot be registered again for the same instance id (a local tombstone). Distinct replacement bytes remain removable only with a matching new statement. Older removal statements do not become valid again after later removal/replacement cycles. ReplayGuard remains mandatory. Registration-state binding supplements replay protection; it does not replace it. Store mutations run under `RegistryStore::transact` so the digest verified is the state atomically removed. Tombstones last as long as the store file; see [STORAGE.md](STORAGE.md).

## Fail closed

- Expired or revoked membership
- Stale or unavailable revocation knowledge
- Tampered signed metadata
- Replay of an accepted registration JWS (hashed nonce)
- Expired discovery cache with an unavailable Registry

Unsigned HTTP errors from a Registry must not be treated as authenticated lookup results. mesh-http response authentication still applies to HTTP adapter calls.
