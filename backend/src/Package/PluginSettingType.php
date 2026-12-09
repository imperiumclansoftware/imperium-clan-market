<?php

declare(strict_types=1);

namespace App\Package;

/** Type d'un réglage de plugin (champ « settings » du manifeste). */
enum PluginSettingType: string
{
    case Text = 'text';
    /** Valeur sensible (jeton, mot de passe) : chiffrée en base, jamais renvoyée au navigateur. */
    case Secret = 'secret';
    case Url = 'url';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Choice = 'choice';
}
