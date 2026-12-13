# Architecture

Identity remains the common authority for workload trust. The Registry records *where* a service instance currently is and *which* endpoints it advertises. It does not execute business operations.

## Control plane vs data plane

1. A node bootstraps with local identity material and one or more Registry *addresses*. An address is not a credential.
2. The node registers a signed service definition and instance record over authenticated mesh-http.
3. Consumers look up a logical service id (`sales`, `inventory`) and cache the verified view.
4. Subsequent business invocations use mesh-http directly to the advertised instance URL.

Stopping the Registry after a successful lookup does not stop still-valid cached communication. Expired cache plus an unavailable Registry fails closed.

## Registration lifecycle

- `registerService` accepts a member-signed canonical definition (manifest version 2).
- `registerInstance` / `renewInstance` accept a member-signed instance record with a bounded `notAfter`.
- `removeInstance` accepts a member signature over one stored registration. The reconstructed canonical payload includes `registration_digest` = SHA-256 of that instance document. A replacement or renewal with different bytes is a different digest. Identical payload bytes cannot be re-registered after removal. `RegistryWriter` still takes `InstanceId` and `Signature` only.
- A lower definition revision cannot overwrite a higher one. The same revision with different bytes is rejected.
- Registration expiry is not membership expiry. An active registration cannot outlive membership.

`RegistryWriter::removeInstance` supplies only `InstanceId` and `Signature`. This implementation reconstructs the canonical removal payload from the stored instance. That is the smallest interpretation that can verify a detached JWS without changing published contracts.

## Discovery

`RegistryReader::lookup` returns a `ServiceView` after membership and validity checks. `CachedRegistryReader` remembers that view until `min(cache TTL, definition notAfter, instance notAfter)`.

`Gemvc\Mesh\Registry\Http\DiscoveredPeerCatalog` is an HTTP-only adapter that fills mesh-http's add-only `StaticServiceCatalog`. DestinationGuard still requires the instance URL to match local `TransportPolicy` for that peer. Registry metadata cannot disable TLS verification. The Registry core does not import this class.

See [INVARIANTS.md](INVARIANTS.md).

## Instance selection

`ObservedInstanceSelector` skips expired instances and instances with a fresh `NotReady` observation. Unknown health remains selectable. Weighted load balancing is out of scope.
