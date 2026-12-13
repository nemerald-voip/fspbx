<?php

namespace Tests\Unit;

use App\Services\GatewayReferenceResolver;
use PHPUnit\Framework\TestCase;

class GatewayReferenceResolverTest extends TestCase
{
    public function test_it_extracts_a_single_gateway(): void
    {
        $this->assertSame(
            ['e7dcca26-3ff2-433d-97de-ba92b262158c'],
            GatewayReferenceResolver::extractUuids('sofia/gateway/e7dcca26-3ff2-433d-97de-ba92b262158c/1$1')
        );
    }

    public function test_it_extracts_failover_gateways_in_order_lowercased_and_once(): void
    {
        $data = '{ignore_early_media=true}sofia/gateway/E5E771D3-0922-46F7-9EFC-2653799E0716/$1'
            . '|sofia/gateway/e7dcca26-3ff2-433d-97de-ba92b262158c/1$1'
            . '|sofia/gateway/e5e771d3-0922-46f7-9efc-2653799e0716/1$1';

        $this->assertSame(
            ['e5e771d3-0922-46f7-9efc-2653799e0716', 'e7dcca26-3ff2-433d-97de-ba92b262158c'],
            GatewayReferenceResolver::extractUuids($data)
        );
    }

    public function test_it_ignores_named_and_variable_gateways(): void
    {
        $this->assertSame([], GatewayReferenceResolver::extractUuids('sofia/gateway/mycarrier/$1'));
        $this->assertSame([], GatewayReferenceResolver::extractUuids('sofia/gateway/${default_gateway}/$1'));
        $this->assertSame([], GatewayReferenceResolver::extractUuids('user/101@example.com'));
        $this->assertSame([], GatewayReferenceResolver::extractUuids(null));
    }

    public function test_it_requires_a_path_separator_after_the_uuid(): void
    {
        $this->assertSame(
            [],
            GatewayReferenceResolver::extractUuids('sofia/gateway/e7dcca26-3ff2-433d-97de-ba92b262158c')
        );
    }
}
