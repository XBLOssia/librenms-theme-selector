<?php

namespace Xblossia\ThemeSelector\Http\Middleware;

use App\Facades\LibrenmsConfig;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Xblossia\ThemeSelector\GraphPalette;
use Xblossia\ThemeSelector\Graph\InteractivePortSeries;
use Xblossia\ThemeSelector\Modes;
use Xblossia\ThemeSelector\SkinResolver;

/**
 * Gives each user's graphs their own skin's colours.
 *
 * Added to the `web` group, so it runs after the session starts and before
 * the graph route's own middleware. It only does anything on /graph (and
 * /graph.php, which core rewrites to it) or /graph-data, and only changes LibreNMS's
 * in-memory config for the current request: LibrenmsConfig::set() never
 * writes to the database or the config cache. The next request, and every
 * other user, sees the persistent config as it was.
 *
 * Any failure leaves the graph in the instance's persistent colours.
 */
class GraphColours
{
    public function __construct(
        private readonly SkinResolver $resolver,
        private readonly GraphPalette $palette,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $interactivePalette = null;
        if ($request->is('graph', 'graph/*', 'graph-data')) {
            try {
                // A request with no session user (signed URL, allowed IP)
                // resolves to the instance default, which the config holds.
                $user = Auth::user();
                if ($user !== null) {
                    // LibreNMS draws a graph light or dark by the request's own `style`, else the
                    // session's (GraphParameters), so that decides which of the user's two skins applies.
                    $style = $request->input('style') ?: session('applied_site_style');
                    $style = is_string($style) ? $style : '';
                    $mode = $style === 'dark' ? Modes::DARK : Modes::LIGHT;
                    $skin = $this->resolver->forUser($user, $mode);
                    $overrides = $this->palette->overridesFor(
                        $skin,
                        $mode,
                        $this->resolver->default(Modes::DARK),
                        $this->resolver->default(Modes::LIGHT),
                    );
                    foreach ($overrides as $key => $value) {
                        LibrenmsConfig::set($key, $value);
                    }
                    if ($request->is('graph-data') && $request->input('type') === 'port_bits' && $skin !== null) {
                        $interactivePalette = $this->palette->palette($skin, $mode);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('ThemeSelector: per-user graph colours skipped: ' . $e->getMessage());
            }
        }

        $response = $next($request);
        if ($interactivePalette !== null && $response instanceof JsonResponse && $response->getStatusCode() === 200) {
            try {
                $data = $response->getData(true);
                if (is_array($data)) {
                    $response->setData(InteractivePortSeries::recolour($data,
                        $interactivePalette['graph_colours.port_in'] ?? null,
                        $interactivePalette['graph_colours.port_out'] ?? null));
                }
            } catch (Throwable $e) {
                Log::warning('ThemeSelector: interactive graph colours skipped: ' . $e->getMessage());
            }
        }
        return $response;
    }
}
