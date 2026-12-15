<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsPreflightTest extends TestCase
{
    private function preflight(string $uri)
    {
        return $this->call('OPTIONS', $uri, [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
        ]);
    }

    public function test_preflight_is_cacheable_by_the_browser_and_allows_the_auth_header(): void
    {
        $response = $this->preflight('/api/profile');

        $response->assertNoContent();
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $response->assertHeader('Access-Control-Max-Age', '7200');
        $this->assertStringContainsStringIgnoringCase('authorization', $response->headers->get('Access-Control-Allow-Headers'));
    }

    public function test_preflight_answers_with_the_request_protocol_so_the_connection_stays_open(): void
    {
        $this->assertSame('1.1', $this->preflight('/api/profile')->baseResponse->getProtocolVersion());
    }

    public function test_preflight_does_not_authenticate_or_expose_data(): void
    {
        $response = $this->preflight('/api/user/stages-list/1');

        $response->assertNoContent();
        $this->assertSame('', $response->getContent());
    }

    public function test_real_request_still_requires_authentication(): void
    {
        $this->getJson('/api/profile', ['Origin' => 'http://localhost:5173'])
            ->assertStatus(401)
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
