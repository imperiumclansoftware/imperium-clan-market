<?php

declare(strict_types=1);

namespace App\Setup;

/** Refus de la création du premier administrateur (message affiché tel quel). */
final class SetupException extends \RuntimeException
{
}
