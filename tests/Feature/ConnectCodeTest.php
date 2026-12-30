<?php

namespace PayHook\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use PayHook\Laravel\Data\ConnectCode;
use PayHook\Laravel\Events\HeartbeatReceived;
use PayHook\Laravel\Facades\PayHook;
use PayHook\Laravel\PayHookManager;
use PayHook\Laravel\Tests\TestCase;

class ConnectCodeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::useOrigin('https://toko.example');
        URL::forceScheme('https');
    }

    private function config(array $values): void
    {
        config($values);
        $this->app->forgetInstance(PayHookManager::class);
        PayHook::clearResolvedInstances();
    }

    public function test_code_describes_the_built_in_endpoints(): void
    {
        $this->assertSame([
            'payhook_connect' => 1,
            'name' => 'Toko Saya',
            'webhook' => ['url' => 'https://toko.example/payhook/webhook', 'auth' => 'bearer', 'token' => 'test-token', 'secret' => 'test-secret'],
            'heartbeat' => ['url' => 'https://toko.example/payhook/heartbeat'],
        ], json_decode(PayHook::connectCode('Toko Saya')->toJson(), true));
    }

    public function test_heartbeat_gets_its_own_bearer_token_when_the_webhook_uses_an_api_key(): void
    {
        $this->config(['payhook.auth' => 'api_key', 'payhook.api_key_header' => 'X-Toko', 'payhook.heartbeat.token' => 'hb-token']);
        $code = PayHook::connectCode()->jsonSerialize();

        $this->assertSame('X-Toko', $code['webhook']['header']);
        $this->assertSame('hb-token', $code['heartbeat']['token']);

        // Token yang tertulis di kode benar-benar diterima endpoint heartbeat
        Event::fake([HeartbeatReceived::class]);
        $this->payhookPost('/payhook/heartbeat', ['type' => 'heartbeat', 'device_id' => 'ph-1', 'listener_connected' => true],
            ['Authorization' => 'Bearer ' . $code['heartbeat']['token']])->assertOk();
    }

    public function test_no_heartbeat_without_a_token_it_could_use(): void
    {
        $this->config(['payhook.auth' => 'none', 'payhook.token' => null]);
        $code = PayHook::connectCode()->jsonSerialize();

        $this->assertArrayNotHasKey('heartbeat', $code);
        $this->assertArrayNotHasKey('token', $code['webhook']);
    }

    public function test_insecure_or_incomplete_codes_are_refused(): void
    {
        foreach ([['http://toko.example/w', 't', 'bearer'], ['https://toko.example/w', '', 'bearer'], ['https://toko.example/w', 't', 'digest']] as [$url, $token, $auth]) {
            try {
                new ConnectCode('Toko', $url, token: $token, auth: $auth);
                $this->fail("Seharusnya ditolak: {$url} {$auth}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_qr_is_drawn_as_svg(): void
    {
        $this->assertStringContainsString('<svg', PayHook::connectCode('Toko Ünik')->toSvg());
    }

    public function test_command_prints_the_code(): void
    {
        $this->assertSame(0, Artisan::call('payhook:connect', ['--name' => 'Kafe', '--text' => true]));
        $this->assertStringContainsString(PayHook::connectCode('Kafe')->toJson(), Artisan::output());
        $this->assertSame(0, Artisan::call('payhook:connect'));
        $this->assertStringContainsString('█', Artisan::output());

        $this->config(['payhook.token' => null]);
        $this->assertSame(1, Artisan::call('payhook:connect'));
    }
}
