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

`AdvertisedDestinationPolicy` reuses mesh-http `DestinationGuard::validatedBase`. Plain HTTP is optional and explicit. Host suffixes, when configured, constrain advertised DNS names. Docker names such as `inventory` remain valid when suffixes are empty. A malicious registration cannot turn mesh-http into an open proxy.

## Fail closed

- Expired or revoked membership
- Stale or unavailable revocation knowledge
- Tampered signed metadata
- Replay of an accepted registration JWS (hashed nonce)
- Expired discovery cache with an unavailable Registry

Unsigned HTTP errors from a Registry must not be treated as authenticated lookup results. mesh-http response authentication still applies to HTTP adapter calls.
