<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Tests\TestCase;

class ShopeeReturnRouteTest extends TestCase
{
    public function test_retur_shopee_routes_are_registered(): void
    {
        $routes = app('router')->getRoutes();

        $this->assertSame(
            'shopeeReturn.index',
            $routes->match(Request::create('/admin/shopee-returns'))->getName()
        );
        $this->assertSame(
            'shopeeReturn.sync',
            $routes->match(Request::create('/admin/shopee-returns/sync', 'POST'))->getName()
        );
        $this->assertSame(
            'shopeeReturn.show',
            $routes->match(Request::create('/admin/shopee-returns/123'))->getName()
        );
        $this->assertSame(
            'webhook.shopee.syncReturns',
            $routes->match(Request::create('/shopee/sync-returns'))->getName()
        );
    }
}
