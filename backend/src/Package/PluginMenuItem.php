<?php

declare(strict_types=1);

namespace App\Package;

/** Entrée de menu déclarée par un plugin : chemin relatif à la route du plugin (/p/{id}/{path}). */
final readonly class PluginMenuItem
{
    public function __construct(
        public string $label,
        public string $path,
        public ?string $icon = null,
        /** Code relatif d'un droit déclaré par le plugin, requis pour voir l'entrée */
        public ?string $permission = null,
    ) {
    }
}
