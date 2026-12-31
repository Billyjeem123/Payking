<?php

namespace Tests\Unit;

use App\Services\SogoAfricaService;
use ReflectionMethod;
use Tests\TestCase;

class SogoElectricityMeterTypeTest extends TestCase
{
    private function normalize(array $data): string
    {
        $service = new SogoAfricaService();
        $method = new ReflectionMethod($service, 'normalizeElectricityMeterType');
        $method->setAccessible(true);

        return $method->invoke($service, $data);
    }

    public function test_normalizes_prepaid_and_postpaid_across_supported_request_keys(): void
    {
        $this->assertSame('postpaid', $this->normalize(['variation_code' => 'Postpaid']));
        $this->assertSame('prepaid', $this->normalize(['variation_code' => '  PREPAID ']));
        $this->assertSame('postpaid', $this->normalize(['payment_type' => 'postpaid']));
        $this->assertSame('postpaid', $this->normalize(['meter_type' => 'POSTPAID']));
        $this->assertSame('prepaid', $this->normalize([]));
        $this->assertSame('prepaid', $this->normalize(['variation_code' => 'unexpected']));
    }
}
