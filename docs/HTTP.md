# HTTP adapter

`HttpRegistryClient` implements `RegistryWriter` and `RegistryReader` using the published `SynchronousInvoker` contract. When that invoker is mesh-http, all methods are mesh-authenticated. This class does not import `Gemvc\Mesh\Http\*` types.

`RegistryHttpFacade` and `DiscoveredPeerCatalog` do import mesh-http types. They are unused unless `gemvc/mesh-http` is installed.

`RegistryEndpoints` publishes:

| API method | Path |
|---|---|
| registerService | `POST /api/Registry/registerService` |
| registerInstance | `POST /api/Registry/registerInstance` |
| renewInstance | `POST /api/Registry/renewInstance` |
| removeInstance | `POST /api/Registry/removeInstance` |
| lookup | `POST /api/Registry/lookup` |
| snapshot | `POST /api/Registry/snapshot` |

Bodies for mutations are the canonical signed document encoding (`SignedDocumentCodec`). Lookup sends `{"service_id":"inventory"}` and returns encoded definition plus instances.

`LocalRegistry` has no HTTP dependency. GEMVC nodes enable the HTTP surface only when the Registry capability is configured.

Bootstrap routing to the Registry uses mesh-http static peers. That is the allowed exception to discovery: you must already trust a Registry address. Discovered business peers then use mesh-http without the Registry on the path.
