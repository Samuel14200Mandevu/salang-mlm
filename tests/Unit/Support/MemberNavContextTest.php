<?php

namespace Tests\Unit\Support;

use App\Support\MemberNavContext;
use Illuminate\Http\Request;
use Tests\TestCase;

class MemberNavContextTest extends TestCase
{
    public function test_query_nav_home_is_remembered(): void
    {
        $request = Request::create('/commissions?nav=home', 'GET');
        $request->setLaravelSession($this->app['session']->driver());
        $request->setRouteResolver(function () {
            $route = new \Illuminate\Routing\Route(['GET'], 'commissions', []);
            $route->name('commissions.index');

            return $route;
        });

        MemberNavContext::rememberFromRequest($request);

        $this->assertSame(MemberNavContext::HOME, MemberNavContext::current());
        $this->assertTrue(MemberNavContext::commissionsUnderHome());
    }

    public function test_query_nav_wallet_is_remembered(): void
    {
        $request = Request::create('/commissions?nav=wallet', 'GET');
        $request->setLaravelSession($this->app['session']->driver());
        $request->setRouteResolver(function () {
            $route = new \Illuminate\Routing\Route(['GET'], 'commissions', []);
            $route->name('commissions.index');

            return $route;
        });

        MemberNavContext::rememberFromRequest($request);

        $this->assertSame(MemberNavContext::WALLET, MemberNavContext::current());
        $this->assertFalse(MemberNavContext::commissionsUnderHome());
    }
}
