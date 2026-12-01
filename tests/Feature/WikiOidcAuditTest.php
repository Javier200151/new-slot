<?php

namespace Tests\Feature;

use Spatie\Activitylog\Support\ActivityLogStatus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class WikiOidcAuditTest extends TestCase
{
    public function test_invalid_client_and_valid_client_invalid_code_are_distinguished(): void
    {
        config(['wiki_oidc.enabled' => true, 'wiki_oidc.client_id' => 'test-wiki',
            'wiki_oidc.client_secret' => 'test-secret', 'wiki_oidc.redirect_uri' => 'https://wiki.example.test/callback',
            'activitylog.enabled' => true]);
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['log_name','event','description','subject_type','causer_type','correlation_id','source','request_method','route_name','url','ip_address','user_agent','actor_nick','subject_table','subject_label'] as $field) {
                $table->text($field)->nullable();
            }
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('causer_id')->nullable();
            $table->json('properties')->nullable();
            $table->json('attribute_changes')->nullable();
            $table->timestamps();
        });
        app(ActivityLogStatus::class)->enable();
        $this->postJson('/oauth/token', ['client_id' => 'test-wiki', 'client_secret' => 'bad-secret'])->assertUnauthorized();
        $this->postJson('/oauth/token', ['client_id' => 'test-wiki', 'client_secret' => 'test-secret',
            'grant_type' => 'authorization_code', 'redirect_uri' => 'https://wiki.example.test/callback', 'code' => 'bad-code'])->assertStatus(400);
        $logs = Activity::query()->where('event', 'wiki_oidc_exchange_rejected')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame('Invitado', $logs[0]->actor_nick);
        $this->assertSame('Wiki · BookStack', $logs[1]->actor_nick);
        $this->assertFalse($logs[0]->properties->get('client_verified'));
        $this->assertTrue($logs[1]->properties->get('client_verified'));
        $this->assertSame('invalid_code_format', $logs[1]->properties->get('reason'));
        $this->assertStringNotContainsString('test-secret', $logs->toJson());
        $this->assertStringNotContainsString('bad-code', $logs->toJson());
        $this->assertSame(0, Activity::query()->whereIn('event', ['request_action','request_denied'])->count());
    }
}
