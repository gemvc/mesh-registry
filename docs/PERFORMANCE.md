# Performance

Local in-process measurements on PHP 8.5.6. Sample count 30. Methodology: `tests/Benchmark/run.php` after a single enrollment. This is not Docker and not production capacity.

| Operation | p50 |
|---|---|
| registerService + registerInstance | 1.385 ms |
| lookup (no cache) | 0.152 ms |
| lookup (valid local cache) | < 0.001 ms |

Direct invocation latency after discovery is mesh-http’s existing HTTP round trip. The Registry is not on that path. Compare discovered-and-cached business calls to static-routing lab calls using the same `Sales/createOrder` operation once the Docker overlay is running.

PHP 8.2 was not installed on this workstation; CI is configured for 8.2 and 8.5.
