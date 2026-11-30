<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Inertia\LazyProp;
use Inertia\Response;
use PHPUnit\Framework\TestCase;

class InstallationLazyMaterialPropsTest extends TestCase
{
    public function test_materials_are_omitted_on_first_load_and_included_on_partial_reload(): void
    {
        $container = new Container();
        $container->instance('app', $container);
        Facade::setFacadeApplication($container);
        $response = new Response('Customers/Installed', []);
        $props = [
            'customers' => ['example'],
            'materials' => new LazyProp(fn () => ['material']),
            'materialTransactions' => new LazyProp(fn () => ['transaction']),
        ];

        $initial = $response->resolvePartialProps(Request::create('/customers/installed'), $props);
        $this->assertSame(['customers'], array_keys($initial));

        $partial = Request::create('/customers/installed');
        $partial->headers->set('X-Inertia-Partial-Component', 'Customers/Installed');
        $partial->headers->set('X-Inertia-Partial-Data', 'materials,materialTransactions');
        $loaded = $response->resolvePartialProps($partial, $props);
        $this->assertSame(['materials', 'materialTransactions'], array_keys($loaded));
        $this->assertSame(['material'], $loaded['materials']());
        $this->assertSame(['transaction'], $loaded['materialTransactions']());
        Facade::setFacadeApplication(null);
    }
}
