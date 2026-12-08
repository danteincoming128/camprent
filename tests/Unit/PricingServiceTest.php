<?php

namespace Tests\Unit;

use App\Services\NetworkService;
use App\Services\PricingService;
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    public function test_lama_sewa_dihitung_per_hari_minimal_satu(): void
    {
        $p = new PricingService;
        $this->assertSame(2, $p->lamaSewa('2026-12-10', '2026-12-12'));
        $this->assertSame(1, $p->lamaSewa('2026-12-10', '2026-12-10'));
        $this->assertSame(1, $p->lamaSewa('2026-12-10', '2026-12-11'));
    }

    public function test_dp_default_tiga_puluh_persen(): void
    {
        $this->assertSame(45000, (new PricingService)->dp(150000));
    }

    public function test_host_lokal_tidak_dipakai_untuk_qr(): void
    {
        $n = new NetworkService;
        $this->assertTrue($n->hostLokal('127.0.0.1'));
        $this->assertTrue($n->hostLokal('localhost'));
        $this->assertTrue($n->hostLokal('camprent.test'));
        $this->assertFalse($n->hostLokal('192.168.1.5'));
    }
}
