<?php

declare(strict_types=1);

namespace App\Package;

/**
 * Copie de imperium-clan-central (src/Plugin/Manifest) : garder les deux copies identiques.
 *
 * Widget de tableau de bord déclaré par un plugin (frontend.widgets) : composant exporté par le module
 * `frontend.widgetsModule` du remote, sous la clé `code`. Tailles en colonnes × lignes d'une grille de 12 colonnes.
 */
final readonly class PluginWidget
{
    public const string CODE_PATTERN = '/^[a-z][a-z0-9-]{0,39}$/';

    /** @param array{w: int, h: int} $defaultSize */
    public function __construct(
        public string $code,
        public string $title,
        public string $description,
        public ?string $icon,
        /** Code relatif d'un droit déclaré par le plugin, requis pour voir le widget */
        public ?string $permission,
        public array $defaultSize,
        public ?int $minW = null,
        public ?int $minH = null,
        public ?int $maxW = null,
        public ?int $maxH = null,
        public ?int $maxInstances = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(?string $fullPermission): array
    {
        return array_filter([
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'icon' => $this->icon,
            'permission' => $fullPermission,
            'defaultSize' => $this->defaultSize,
            'minW' => $this->minW,
            'minH' => $this->minH,
            'maxW' => $this->maxW,
            'maxH' => $this->maxH,
            'maxInstances' => $this->maxInstances,
        ], static fn (mixed $v): bool => null !== $v && '' !== $v);
    }
}
