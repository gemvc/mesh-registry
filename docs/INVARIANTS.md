# Architectural invariants (0.1.0)

- One shared Registry implementation (`LocalRegistry`) for all Mesh transports.
- Registration, discovery, storage, cache, manifest verification, and instance lifecycle live in the transport-independent core.
- HTTP-specific types live under `src/Http/`. They are not imported by `Local/`, `Store/`, `Cache/`, `Canonical/`, `Document/`, `Destination/`, or `Health/`.
- `gemvc/mesh-http` is optional (`suggest` / `require-dev`). Production `composer require gemvc/mesh-registry` does not install an HTTP stack. Installing `gemvc/mesh-http` is required only to *use* the HTTP adapter classes.
- No circular package dependencies: registry → contracts + identity; HTTP adapter → mesh-http (optional); mesh-http must not depend on mesh-registry.
- One shared contracts package (`gemvc/mesh-contracts`) and one shared identity package (`gemvc/mesh-identity`).
- Independent transport packages must not depend on mesh-registry.
- Static routing in mesh-http remains available. The invoker depends on `ServiceResolver`; local destination policy is a separate lookup.
- Destination membership must be assessed before transmission. Response authentication remains mandatory.
- The Registry is not on the business request path. After discovery, nodes invoke peers directly.
- A cached `ServiceView` is metadata with a TTL. It does not replace membership assessment, revocation freshness, destination policy, or response authentication at invocation time.
- Registry storage is replaceable (`RegistryStore`). Version 0.1.0 has no distributed consistency, consensus, or multi-writer guarantee.
- RabbitMQ, Kafka, aggregator, HMAC, Ed25519, and Fast Internal Trust are out of scope.
