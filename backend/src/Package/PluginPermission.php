<?php

declare(strict_types=1);

namespace App\Package;

/** Droit déclaré par un plugin. Code complet en base : "{id du plugin}.{code}". */
final readonly class PluginPermission
{
    public function __construct(
        public string $code,
        public string $label,
        public string $description,
    ) {
    }
}
