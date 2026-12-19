<?php

namespace Tests\Feature;

use App\Services\InstagramTokenManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class InstagramTokenRenewalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('instagram_tokens');
        Schema::create('instagram_tokens', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('token_ciphertext');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamp('initialized_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error_code', 32)->nullable();
            $table->text('last_error_message')->nullable();
            $table->string('env_fingerprint', 64)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        config()->set('services.instagram.access_token', 'initial-long-lived-token');
    }

    public function test_it_refreshes_and_encrypts_the_new_token(): void
    {
        Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response([
            'access_token' => 'rotated-token', 'token_type' => 'bearer', 'expires_in' => 5183944,
        ], 200)]);

        $result = app(InstagramTokenManager::class)->refresh();
        $row = DB::table('instagram_tokens')->where('id', 1)->first();

        $this->assertNotNull($row);
        $this->assertNotSame('rotated-token', $row->token_ciphertext);
        $this->assertSame('rotated-token', Crypt::decryptString($row->token_ciphertext));
        $this->assertSame('rotated-token', app(InstagramTokenManager::class)->token());
        $this->assertNotNull($result['expires_at']);
    }

    public function test_automatic_refresh_waits_thirty_days_and_then_renews(): void
    {
        Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response([
            'access_token' => 'rotated-token', 'expires_in' => 5183944,
        ], 200)]);
        $manager = app(InstagramTokenManager::class);
        $this->assertFalse($manager->refreshIfDue());
        Http::assertNothingSent();
        DB::table('instagram_tokens')->where('id', 1)->update(['initialized_at' => now()->subDays(31)]);
        $this->assertTrue($manager->refreshIfDue());
        $this->assertSame('rotated-token', $manager->token());
        $this->assertFalse($manager->status()['needs_attention']);
    }

    public function test_failed_automatic_refresh_records_diagnostic_and_can_retry(): void
    {
        Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response([
            'error' => ['code' => 190, 'message' => 'Expired'],
        ], 401)]);
        $manager = app(InstagramTokenManager::class);
        $manager->token();
        DB::table('instagram_tokens')->where('id', 1)->update(['initialized_at' => now()->subDays(31)]);
        try {
            $manager->refreshIfDue();
            $this->fail('Expected failure');
        } catch (\RuntimeException) {
            $this->assertTrue($manager->status()['needs_attention']);
            $this->assertSame('190', DB::table('instagram_tokens')->where('id', 1)->value('last_error_code'));
            $this->assertSame('initial-long-lived-token', $manager->token());
        }
    }

    public function test_new_env_token_replaces_expired_database_token(): void
    {
        $manager = app(InstagramTokenManager::class);
        $manager->token();
        config()->set('services.instagram.access_token', 'reauthorized-token');
        $this->assertSame('reauthorized-token', $manager->token());
    }


    public function test_failed_refresh_does_not_replace_the_existing_token(): void
    {
        Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response([
            'error' => ['code' => 190, 'message' => 'Expired'],
        ], 401)]);

        try {
            app(InstagramTokenManager::class)->refresh();
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Meta rechazó', $exception->getMessage());
        }
        $this->assertSame('initial-long-lived-token', app(InstagramTokenManager::class)->token());
        $this->assertSame(1, DB::table('instagram_tokens')->count());
    }
}
