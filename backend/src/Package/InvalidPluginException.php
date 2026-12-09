<?php

declare(strict_types=1);

namespace App\Package;

/** Paquet, manifeste ou registre refusé. Le message est destiné à l'administrateur : il ne contient aucun secret. */
final class InvalidPluginException extends \RuntimeException
{
}
