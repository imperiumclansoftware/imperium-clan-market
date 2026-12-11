<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire de création du premier administrateur (installation). */
final readonly class SetupInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        public string $code = '',
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\Length(max: 80)]
        public string $displayName = '',
        #[Assert\NotBlank]
        #[Assert\Length(min: 12, max: 4096)]
        #[Assert\PasswordStrength]
        #[Assert\NotCompromisedPassword(skipOnError: true)]
        public string $password = '',
    ) {
    }
}
