<?php

declare(strict_types=1);

namespace App\Package;

/** Rôle proposé par un plugin. Code complet en base : "{id du plugin}.{code}". */
final readonly class PluginRole
{
    /** @param list<string> $permissions codes relatifs de droits déclarés par le plugin */
    public function __construct(
        public string $code,
        public string $name,
        public string $description,
        public array $permissions,
    ) {
    }
}
