<?php

namespace Tests\Unit;

use App\Services\QuickEkycAadhaarService;
use PHPUnit\Framework\TestCase;

class QuickEkycAadhaarServiceTest extends TestCase
{
    private QuickEkycAadhaarService $kyc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kyc = new QuickEkycAadhaarService();
    }

    public function test_curl_success_wrapper_does_not_approve_a_failed_otp(): void
    {
        $wrapped = (object) [
            'status' => true,
            'message' => 'data fetched',
            'data' => (object) [
                'status' => 'error',
                'message' => 'Invalid OTP',
                'data' => (object) [],
            ],
        ];

        $this->assertFalse($this->kyc->otpVerified($wrapped));
        $this->assertSame('Invalid OTP', $this->kyc->failureMessage($wrapped, 'fallback'));
    }

    public function test_success_without_identity_does_not_approve(): void
    {
        $wrapped = (object) [
            'status' => true,
            'data' => (object) [
                'status' => 'success',
                'data' => (object) [],
            ],
        ];

        $this->assertFalse($this->kyc->otpVerified($wrapped));
    }

    public function test_success_with_aadhaar_identity_approves(): void
    {
        $wrapped = (object) [
            'status' => true,
            'data' => (object) [
                'status' => 'success',
                'request_id' => 100000,
                'data' => (object) [
                    'full_name' => 'ROHIT SHARMA',
                    'dob' => '1990-01-15',
                    'aadhaar_number' => 'XXXXXXXX4821',
                ],
            ],
        ];

        $this->assertTrue($this->kyc->otpVerified($wrapped));
        $this->assertTrue($this->kyc->identityMatchesAadhaar($wrapped, '123456784821'));
        $this->assertFalse($this->kyc->identityMatchesAadhaar($wrapped, '123456789999'));
    }

    public function test_success_without_aadhaar_number_does_not_approve(): void
    {
        $wrapped = (object) [
            'status' => true,
            'data' => (object) [
                'status' => 'success',
                'data' => (object) [
                    'full_name' => 'ROHIT SHARMA',
                    'gender' => 'M',
                ],
            ],
        ];

        $this->assertFalse($this->kyc->otpVerified($wrapped));
    }

    public function test_generate_otp_requires_provider_success_and_request_id(): void
    {
        $failed = (object) [
            'status' => true,
            'data' => (object) [
                'status' => 'error',
                'message' => 'Invalid Aadhaar',
                'request_id' => 55,
            ],
        ];
        $ok = (object) [
            'status' => true,
            'data' => (object) [
                'status' => 'success',
                'request_id' => 100000,
            ],
        ];

        $this->assertNull($this->kyc->otpRequestId($failed));
        $this->assertSame('100000', $this->kyc->otpRequestId($ok));
    }

    public function test_transport_failure_is_not_verified(): void
    {
        $wrapped = (object) [
            'status' => false,
            'message' => 'Could not resolve host',
        ];

        $this->assertFalse($this->kyc->otpVerified($wrapped));
        $this->assertNull($this->kyc->otpRequestId($wrapped));
    }
}
