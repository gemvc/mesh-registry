<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Discovery;

use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Http\Destination\TransportPolicy;
use Gemvc\Mesh\Http\Routing\StaticPeer;
use Gemvc\Mesh\Http\Routing\StaticServiceCatalog;

/**
 * Builds a mesh-http catalog from verified registry views.
 * Destination policy still binds each instance URL; registry metadata cannot disable TLS.
 */
final class DiscoveredPeerCatalog
{
    /**
     * @param list<ServiceView> $views
     */
    public static function build(array $views, bool $allowPlainHttp): StaticServiceCatalog
    {
        $catalog = new StaticServiceCatalog();
        foreach ($views as $view) {
            foreach ($view->instances as $instance) {
                $catalog->add(new StaticPeer(
                    $view->definition,
                    $instance,
                    new TransportPolicy(
                        $instance->serviceId,
                        $instance->instanceId,
                        $instance->baseUrl,
                        $allowPlainHttp,
                    ),
                ));
            }
        }

        return $catalog;
    }
}
