<?php

namespace Xblossia\ThemeSelector\Graph;

use LibreNMS\RRD\Backend\RrdBackendInterface;

/** Newer backend contract: export raw readings without changing them. */
final class RecolouringBackendXport implements RrdBackendInterface
{
    use RecolouringBackendOperations;

    public function xport(array $options): array
    {
        return $this->inner->xport($options);
    }
}
