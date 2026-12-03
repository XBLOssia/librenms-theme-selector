<?php

namespace Xblossia\ThemeSelector;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use Throwable;
use Xblossia\ThemeSelector\Console\PublishCommand;
use Xblossia\ThemeSelector\Console\StatusCommand;
use Xblossia\ThemeSelector\Console\ValidateCommand;
use Xblossia\ThemeSelector\Graph\PortSeriesSupport;
use Xblossia\ThemeSelector\Graph\RecolouringBackend;
use Xblossia\ThemeSelector\Graph\RecolouringBackendXport;
use Xblossia\ThemeSelector\Graph\RecolouringRrd;
use Xblossia\ThemeSelector\Hooks\Menu;
use Xblossia\ThemeSelector\Http\Middleware\GraphColours;
use Xblossia\ThemeSelector\Skin\SkinCompiler;
use Xblossia\ThemeSelector\Skin\TokenCatalog;

class ThemeSelectorProvider extends ServiceProvider
{
    public const PLUGIN_NAME = 'ThemeSelector';

    /** Where the plugin comes from: linked from its page, so anyone who uses it can find the source. */
    public const PROJECT_URL = 'https://github.com/XBLOssia/librenms-theme-selector';

    public function register(): void
    {
        $root = dirname(__DIR__);
        $this->app->singleton(Settings::class);
        $this->app->singleton(GraphPalette::class);
        $this->app->singleton(SkinResolver::class);
        $this->app->singleton(Effects::class, fn () => new Effects($root . '/resources/effects'));
        $this->app->singleton(SkinRegistry::class);
        $this->app->singleton(DefaultSkin::class);
        $this->app->singleton(SkinRepository::class, fn ($app) => new SkinRepository(
            public_path(SkinRepository::PUBLIC_DIR),
            $app->make(SkinRegistry::class),
            $root . '/skins',
        ));
        $this->app->singleton(SkinPublisher::class, fn ($app) => new SkinPublisher(
            $root,
            public_path(SkinRepository::PUBLIC_DIR),
            $app->make(SkinRegistry::class),
            Status::installedVersion(),
        ));
        $this->app->singleton(SkinInstaller::class, fn ($app) => new SkinInstaller(
            public_path(SkinRepository::PUBLIC_DIR),
            $app->make(SkinRepository::class),
            $app->make(SkinRegistry::class),
            $app->make(DefaultSkin::class),
        ));
        $this->app->singleton(TokenCatalog::class, fn () => TokenCatalog::fromFile($root . '/resources/token-catalog.json'));
        $this->app->singleton(SkinCompiler::class, fn ($app) => new SkinCompiler($app->make(TokenCatalog::class)));
    }

    public function boot(PluginManagerInterface $pluginManager): void
    {
        // Publish at least one hook on every request, enabled or not:
        // PluginManager::cleanupPlugins() deletes the plugin's row (and its
        // settings) if it registered none.
        $pluginManager->publishHook(self::PLUGIN_NAME, MenuEntryHook::class, Menu::class);

        // Migrations register regardless, so `lnms migrate` (run by daily.sh)
        // creates the table before the plugin is first enabled.
        $this->loadMigrationsFrom(dirname(__DIR__) . '/database/migrations');

        if (! $pluginManager->pluginEnabled(self::PLUGIN_NAME)) {
            return;
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PublishCommand::class, StatusCommand::class, ValidateCommand::class]);
        } else {
            $this->publishSkins();
        }

        // On web requests and in console processes alike: alert emails and chat messages draw
        // graphs from the alert process, which has no session and so uses the instance default.
        $this->recolourPortSeries();

        $this->loadRoutesFrom(dirname(__DIR__) . '/routes/web.php');
        $this->loadViewsFrom(dirname(__DIR__) . '/resources/views', self::PLUGIN_NAME);

        // Not a plugin hook: core has no <head> hook. A second composer on the
        // main layout pushes into its @stack('styles'), which renders after
        // webui.custom_css. See docs/PLUGIN.md.
        View::composer('layouts.librenmsv1', SkinInjector::class);

        // Graph images are drawn server-side from config, so they follow the
        // user's skin through a per-request override on the graph route.
        $this->app['router']->pushMiddlewareToGroup('web', GraphColours::class);
    }

    /**
     * Let the port traffic series follow graph_colours.port_in/port_out without editing core.
     *
     * generic_data.inc.php hard-codes those six colours, so RecolouringRrd rewrites exactly those
     * options just before rrdtool runs. Installed wherever the plugin boots, web or console: web
     * requests draw graphs for users, and the alert process draws them for emails and chat
     * messages (those use the instance default, which is what the config holds). Only if reflection
     * says core's RRD store still has the shape the subclass assumes (a mismatched override would
     * be an uncatchable fatal), and not if something has already resolved the store (its state
     * isn't ours to replace); in both cases graphs are drawn as core draws them. See
     * docs/PLUGIN.md.
     */
    private function recolourPortSeries(): void
    {
        try {
            if (PortSeriesSupport::backendXportCompatible()) {
                if ($this->app->resolved(PortSeriesSupport::BACKEND)) {
                    Log::info('ThemeSelector: port graph colours not installed: the RRD backend was already in use');
                    return;
                }
                $this->app->extend(PortSeriesSupport::BACKEND, fn ($backend) => new RecolouringBackendXport($backend));
                return;
            }
            if (PortSeriesSupport::backendCompatible()) {
                if ($this->app->resolved(PortSeriesSupport::BACKEND)) {
                    Log::info('ThemeSelector: port graph colours not installed: the RRD backend was already in use');
                    return;
                }
                $this->app->extend(PortSeriesSupport::BACKEND, fn ($backend) => new RecolouringBackend($backend));
                return;
            }
            if (! PortSeriesSupport::compatible()) {
                return;
            }
            if ($this->app->resolved(PortSeriesSupport::STORE)) {
                Log::info('ThemeSelector: port graph colours not installed: the RRD store was already in use');

                return;
            }
            // Only replace core's own store: if something else already wrapped it, leave that alone.
            $this->app->extend(PortSeriesSupport::STORE, fn ($store) => $store::class === PortSeriesSupport::STORE ? new RecolouringRrd() : $store);
            // A facade caches the instance it first resolved; make it resolve the extended one.
            \Illuminate\Support\Facades\Facade::clearResolvedInstance(PortSeriesSupport::STORE);
        } catch (Throwable $e) {
            Log::warning('ThemeSelector: port graph colours not installed: ' . $e->getMessage());
        }
    }

    /**
     * Republish the bundled skins after a package update. Runs on web
     * requests, as the webserver user that serves the files; a failure (most
     * likely permissions) is logged and the page carries on with whatever is
     * already published. The first publish after the package's version changes
     * is logged, so the log shows when an update (by daily.sh or by hand) landed.
     */
    private function publishSkins(): void
    {
        try {
            $publisher = $this->app->make(SkinPublisher::class);
            $before = $publisher->publishedVersion();
            if ($publisher->syncIfNeeded() && $before !== null && $publisher->version() !== null && $before !== $publisher->version()) {
                Log::warning('ThemeSelector: updated from ' . $before . ' to ' . $publisher->version());
            }
        } catch (Throwable $e) {
            Log::warning('ThemeSelector: publishing skins failed: ' . $e->getMessage());
        }
    }
}
