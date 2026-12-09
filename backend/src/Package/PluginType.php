<?php

declare(strict_types=1);

namespace App\Package;

/** Nature d'un plugin (champ "type" de plugin.json). */
enum PluginType: string
{
    /** Fonctionnalité pour les membres : pages /p/{id}, entrées dans les menus du site. */
    case Feature = 'feature';
    /** Service sans interface : API, tâches, intégrations (pas de partie frontend). */
    case Service = 'service';
    /** Outil d'administration : pages dans l'Administration (/admin/p/{id}), chacune protégée par un droit. */
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Feature => 'Fonctionnalité',
            self::Service => 'Service',
            self::Admin => 'Administration',
        };
    }
}
