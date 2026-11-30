<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Messaging\FakeChannel;
use App\Messaging\MessagingChannel;
use App\Messaging\Meta\MetaCloudChannel;
use App\Messaging\Meta\MetaWebhookParser;
use App\Services\Mentor\AnthropicLlmClient;
use App\Services\Mentor\LlmClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MessagingChannel::class, function ($app) {
            $config = $app['config']->get('services.whatsapp');

            return match ($config['driver']) {
                'meta' => new MetaCloudChannel($config['meta'], new MetaWebhookParser),
                'fake' => new FakeChannel,
                default => throw new InvalidArgumentException("Unknown WhatsApp driver [{$config['driver']}]"),
            };
        });

        $this->app->singleton(LlmClient::class, function ($app) {
            return new AnthropicLlmClient(
                new AnthropicClient(apiKey: $app['config']->get('services.anthropic.api_key')),
                (float) $app['config']->get('mentor.timeout'),
            );
        });
    }

    public function boot(): void
    {
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
    }
}
