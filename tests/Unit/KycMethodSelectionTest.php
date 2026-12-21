<?php

namespace Tests\Unit;

use App\Services\KycPolicy;
use App\Services\QuickEkycKey;
use PHPUnit\Framework\TestCase;

class KycMethodSelectionTest extends TestCase
{
    public function test_saved_method_wins_over_the_old_manual_switch(): void
    {
        $this->assertSame('quickekyc', KycPolicy::normalizeMethod('quickekyc', true));
        $this->assertSame('apisathi', KycPolicy::normalizeMethod('apisathi', true));
        $this->assertSame('manual', KycPolicy::normalizeMethod('manual', false));
    }

    public function test_missing_method_keeps_the_previous_admin_choice(): void
    {
        $this->assertSame('manual', KycPolicy::normalizeMethod(null, true));
        $this->assertSame('quickekyc', KycPolicy::normalizeMethod('', false));
        $this->assertSame('quickekyc', KycPolicy::normalizeMethod('otp', false));
    }

    public function test_quickekyc_key_shape(): void
    {
        $this->assertTrue(QuickEkycKey::looksValid('abcd1234'));
        $this->assertFalse(QuickEkycKey::looksValid('short'));
        $this->assertFalse(QuickEkycKey::looksValid('has space key'));
    }
}
