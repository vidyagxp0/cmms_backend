<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventStaleResponses;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PreventStaleResponsesTest extends TestCase
{
    private function assertNotCacheable($response): void
    {
        $cacheControl = $response->headers->get('Cache-Control');
        foreach (['no-store', 'no-cache', 'must-revalidate', 'private', 'max-age=0'] as $directive) {
            $this->assertStringContainsString($directive, $cacheControl, "Cache-Control: {$cacheControl}");
        }
        $this->assertStringNotContainsString('public', $cacheControl);
        $response->assertHeader('Pragma', 'no-cache');
        $response->assertHeader('Expires', '0');
    }

    public function test_health_route_is_not_cacheable(): void
    {
        $response = $this->get('/up');
        $response->assertOk();
        $this->assertNotCacheable($response);
    }

    public function test_unauthenticated_api_error_is_not_cacheable_and_keeps_its_status_and_body(): void
    {
        $response = $this->getJson('/api/profile');
        $response->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
        $this->assertNotCacheable($response);
    }

    public function test_unknown_api_route_404_is_not_cacheable(): void
    {
        $response = $this->getJson('/api/this-route-does-not-exist');
        $response->assertNotFound();
        $this->assertNotCacheable($response);
    }

    public function test_wrong_method_405_is_not_cacheable(): void
    {
        $response = $this->getJson('/api/login');
        $response->assertStatus(405);
        $this->assertNotCacheable($response);
    }

    public function test_validation_422_is_not_cacheable(): void
    {
        Route::post('/api/__test/validate', fn (\Illuminate\Http\Request $r) => $r->validate(['name' => 'required']));
        $response = $this->postJson('/api/__test/validate', []);
        $response->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertNotCacheable($response);
    }

    public function test_server_error_is_not_cacheable(): void
    {
        Route::get('/api/__test/boom', fn () => throw new \RuntimeException('boom'));
        $response = $this->getJson('/api/__test/boom');
        $response->assertStatus(500);
        $this->assertNotCacheable($response);
    }

    public function test_json_success_body_and_status_are_unchanged(): void
    {
        Route::get('/api/__test/ok', fn () => response()->json(['data' => [1, 2]], 201, ['X-Custom' => 'kept']));
        $response = $this->getJson('/api/__test/ok');
        $response->assertStatus(201)->assertExactJson(['data' => [1, 2]])->assertHeader('X-Custom', 'kept');
        $this->assertNotCacheable($response);
    }

    public function test_pdf_style_response_with_its_own_private_no_store_header_gets_the_full_policy(): void
    {
        Route::get('/api/__test/pdf', fn () => response('%PDF-1.4', 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="r.pdf"',
            'Cache-Control' => 'private, no-store',
        ]));
        $response = $this->get('/api/__test/pdf');
        $response->assertOk()->assertHeader('Content-Disposition', 'inline; filename="r.pdf"');
        $this->assertSame('%PDF-1.4', $response->getContent());
        $this->assertNotCacheable($response);
    }

    public function test_cors_preflight_still_works(): void
    {
        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://frontend.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        $this->assertContains($response->getStatusCode(), [200, 204]);
        $this->assertNotNull($response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotCacheable($response);
    }

    public function test_explicitly_cacheable_response_is_left_alone(): void
    {
        Route::get('/api/__test/public', fn () => response('x')->setPublic()->setMaxAge(600));
        $response = $this->get('/api/__test/public');
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=600', $response->headers->get('Cache-Control'));
        $response->assertHeaderMissing('Pragma');
    }

    public function test_release_header_is_sent_when_a_release_is_configured(): void
    {
        config(['app.release' => '20261214103000-abc12345']);
        $this->get('/up')->assertHeader('X-App-Release', '20261214103000-abc12345');
        $this->getJson('/api/profile')->assertHeader('X-App-Release', '20261214103000-abc12345');
    }

    public function test_no_release_header_without_a_release(): void
    {
        config(['app.release' => null]);
        $this->get('/up')->assertHeaderMissing('X-App-Release');
    }

    public function test_policy_constant(): void
    {
        $this->assertSame('no-store, no-cache, must-revalidate, private, max-age=0', PreventStaleResponses::CACHE_CONTROL);
    }
}
