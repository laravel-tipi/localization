<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Testing\TestResponse;
use Tipi\Localization\Exceptions\LocaleContextNotFoundException;
use Tipi\Localization\Facades\Localization;

/**
 * Localized routes in a context chosen per request: here a "russia" market
 * that offers Russian and Georgian, with Russian as its default and no
 * English, selected by a request header.
 */
beforeEach(function () {
    $this->useDatabaseLocales(['en', 'ka', 'ru']);
    $this->configureLocalization([
        'contexts.definitions' => [
            'web' => ['locales' => '*'],
            'russia' => ['locales' => ['ru', 'ka'], 'default' => 'ru'],
        ],
    ]);

    $this->resolverCalls = 0;

    Localization::resolveRoutingContextUsing(function (Request $request): ?string {
        $this->resolverCalls++;

        return $request->header('X-Market') === 'russia' ? 'russia' : null;
    });

    $this->localizedRoutes(function (Router $router) {
        $router->get('/', fn () => 'home:'.app()->getLocale())->name('home');
        $router->get('/wines/{wine}', fn () => json_encode([
            'locale' => app()->getLocale(),
            'context' => Localization::context()->name,
            'routing' => Localization::routingContext()->name,
            'ka' => route('wines.show', ['wine' => 10, 'locale' => 'ka'], absolute: false),
            'ru' => route('wines.show', ['wine' => 10, 'locale' => 'ru'], absolute: false),
            'alternates' => Localization::alternates()->map(fn (string $url): string => parse_url($url, PHP_URL_PATH))->all(),
            'switch' => Localization::switchUrl('ka'),
        ]))->name('wines.show');
    }, web: true);
});

afterEach(fn () => Localization::resolveRoutingContextUsing(null));

function market(string $uri): TestResponse
{
    return test()->withHeader('X-Market', 'russia')->get($uri);
}

it('uses the default context when the resolver chooses none', function () {
    $this->get('/')->assertSeeText('home:en');
    $this->get('/ka')->assertSeeText('home:ka');

    expect(Localization::routingContext()->name)->toBe('web');
});

it('serves the routing context\'s locales, its default unprefixed', function () {
    market('/')->assertSeeText('home:ru');
    market('/ka')->assertSeeText('home:ka');
    market('/en')->assertNotFound();
});

it('makes the routing context current on localized routes', function () {
    market('/ka/wines/10')->assertJson(['locale' => 'ka', 'context' => 'russia', 'routing' => 'russia']);
});

it('redirects the prefixed default of the routing context to its unprefixed URL', function () {
    market('/ru/wines/10?page=2')->assertRedirect('/wines/10?page=2')->assertStatus(301);

    $this->flushHeaders()->get('/ru/wines/10')->assertOk();
});

it('generates URLs, alternates and switch links for the routing context', function () {
    market('/ka/wines/10')->assertJson([
        'ka' => '/ka/wines/10',
        'ru' => '/wines/10',
        'alternates' => ['ka' => '/ka/wines/10', 'ru' => '/wines/10', 'x-default' => '/wines/10'],
    ]);

    expect(market('/wines/10')->json('switch'))->toContain('redirect=%2Fka%2Fwines%2F10')
        ->not->toContain('context=');
});

it('switches only to locales of the routing context', function () {
    market('/locale/ka?redirect=/')->assertRedirect('/');
    market('/locale/en?redirect=/')->assertNotFound();

    $this->flushHeaders()->get('/locale/en?redirect=/')->assertRedirect('/');
});

it('negotiates the root route within the routing context', function () {
    $this->configureLocalization(['routing.negotiate_root_locale' => true]);

    $this->withHeaders(['X-Market' => 'russia', 'Accept-Language' => 'ka'])->get('/')->assertRedirect('/ka');
    $this->withHeaders(['X-Market' => 'russia', 'Accept-Language' => 'en'])->get('/')->assertSeeText('home:ru');
});

it('asks the resolver once per request', function () {
    market('/ka/wines/10')->assertOk();

    expect($this->resolverCalls)->toBe(1);
});

it('fails loudly when the resolver names an unknown context', function () {
    Localization::resolveRoutingContextUsing(fn (): string => 'missing');

    Localization::routingContext();
})->throws(LocaleContextNotFoundException::class);
