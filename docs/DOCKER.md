# Docker lab

The existing laboratory `/Users/ali/projects/gemvc-mesh-lab` keeps static routing as the default (`MESH_PEER_*` URLs).

Discovery overlay:

```bash
./scripts/bootstrap.sh
docker compose -f compose.yaml -f compose.discovery.yaml --profile discovery up -d --build
./scripts/test-discovery.sh
```

Services: `sales`, `inventory`, `registry` (`http://registry:80`). Each has its own member key. The network authority private key stays under `identities/authority/` and is not mounted into application containers.

`MESH_AUTO_REGISTER=true` registers on the first request that constructs `MeshRuntime` (lab `health` when auto-register is on). Business calls then resolve logical names through the local verified cache and invoke peers directly.
