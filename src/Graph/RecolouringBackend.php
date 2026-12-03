<?php

namespace Xblossia\ThemeSelector\Graph;

use LibreNMS\RRD\Backend\RrdBackendInterface;

/** Delegate every backend operation, changing only the port graph colors. */
final class RecolouringBackend implements RrdBackendInterface
{
    use RecolouringBackendOperations;
}
