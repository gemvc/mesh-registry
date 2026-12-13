<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Http;

use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Http\Destination\TransportPolicy;
use Gemvc\Mesh\Http\Routing\StaticPeer;
use Gemvc\Mesh\Http\Routing\StaticServiceCatalog;

/**
 * HTTP-only adapter: fills mesh-http's add-only catalog from verified Registry views.
 * Registry core does not depend on this class.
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
