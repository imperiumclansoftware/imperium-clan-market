<?php

declare(strict_types=1);

namespace App\Package;

/**
 * Copie de imperium-clan-central (src/Plugin/Manifest) : garder les deux copies identiques.
 *
 * Réglage déclaré par un plugin (clé d'API, option…), saisi par un administrateur dans Administration › Plugins
 * et lu par le plugin via App\Plugin\Settings\PluginSettings. Les libellés sont traduits dans le domaine du plugin.
 */
final readonly class PluginSetting
{
    public const string CODE_PATTERN = '/^[a-z][a-zA-Z0-9]{0,39}$/';

    /** @param list<array{value: string, label: string}> $choices */
    public function __construct(
        public string $code,
        public string $label,
        public string $description,
        public PluginSettingType $type,
        public bool $required,
        public string|int|bool|null $default,
        public array $choices = [],
        public ?int $min = null,
        public ?int $max = null,
        public int $maxLength = 255,
    ) {
    }

    /**
     * Valeur saisie validée et normalisée selon le type ; lève une exception (message source) si invalide.
     */
    public function normalize(mixed $value): string|int|bool|null
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return match ($this->type) {
            PluginSettingType::Boolean => \is_bool($value) ? $value : throw new InvalidPluginException('Valeur booléenne attendue.'),
            PluginSettingType::Integer => \is_int($value) && (null === $this->min || $value >= $this->min) && (null === $this->max || $value <= $this->max)
                ? $value : throw new InvalidPluginException('Nombre entier hors des bornes autorisées.'),
            PluginSettingType::Choice => \is_string($value) && \in_array($value, array_column($this->choices, 'value'), true)
                ? $value : throw new InvalidPluginException('Choix non proposé.'),
            PluginSettingType::Url => \is_string($value) && mb_strlen($value) <= $this->maxLength && false !== filter_var($value, \FILTER_VALIDATE_URL)
                && 'https' === parse_url($value, \PHP_URL_SCHEME) && null === parse_url($value, \PHP_URL_USER)
                ? $value : throw new InvalidPluginException('Adresse https:// attendue.'),
            PluginSettingType::Text, PluginSettingType::Secret => \is_string($value) && mb_strlen($value) <= $this->maxLength && mb_check_encoding($value, 'UTF-8')
                && 1 !== preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value)
                ? $value : throw new InvalidPluginException('Texte trop long ou caractères non autorisés.'),
        };
    }

    /** @return array<string, mixed> forme publique (sans la valeur) */
    public function toArray(): array
    {
        return array_filter([
            'code' => $this->code,
            'label' => $this->label,
            'description' => $this->description,
            'type' => $this->type->value,
            'required' => $this->required,
            'default' => $this->default,
            'choices' => $this->choices,
            'min' => $this->min,
            'max' => $this->max,
            'maxLength' => $this->maxLength,
        ], static fn (mixed $v): bool => null !== $v && [] !== $v);
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $allowed = ['code', 'label', 'description', 'type', 'required', 'default', 'choices', 'min', 'max', 'maxLength'];
        if ([] !== array_diff(array_map(strval(...), array_keys($data)), $allowed)) {
            throw new InvalidPluginException('Champ inconnu dans "settings".');
        }
        $code = $data['code'] ?? null;
        $label = $data['label'] ?? null;
        $description = $data['description'] ?? '';
        if (!\is_string($code) || 1 !== preg_match(self::CODE_PATTERN, $code)) {
            throw new InvalidPluginException('Champ "settings.code" invalide (ex. "apiToken").');
        }
        if (!\is_string($label) || '' === trim($label) || mb_strlen($label) > 120 || !\is_string($description) || mb_strlen($description) > 300) {
            throw new InvalidPluginException('Champ "settings.label" ou "settings.description" invalide.');
        }
        $type = \is_string($data['type'] ?? null) ? PluginSettingType::tryFrom($data['type']) : null;
        if (null === $type) {
            throw new InvalidPluginException('Champ "settings.type" invalide : text, secret, url, integer, boolean ou choice.');
        }
        $required = $data['required'] ?? false;
        $maxLength = $data['maxLength'] ?? 255;
        $min = $data['min'] ?? null;
        $max = $data['max'] ?? null;
        if (!\is_bool($required) || !\is_int($maxLength) || $maxLength < 1 || $maxLength > 2000
            || (null !== $min && !\is_int($min)) || (null !== $max && !\is_int($max)) || (null !== $min && null !== $max && $min > $max)) {
            throw new InvalidPluginException('Champ "settings" invalide : required, maxLength (1 à 2000), min ou max.');
        }
        $choices = [];
        if (PluginSettingType::Choice === $type) {
            $raw = $data['choices'] ?? null;
            if (!\is_array($raw) || !array_is_list($raw) || [] === $raw || \count($raw) > 30) {
                throw new InvalidPluginException('Champ "settings.choices" : liste de 1 à 30 choix attendue.');
            }
            foreach ($raw as $choice) {
                $value = \is_array($choice) ? ($choice['value'] ?? null) : null;
                $choiceLabel = \is_array($choice) ? ($choice['label'] ?? null) : null;
                if (!\is_string($value) || '' === $value || mb_strlen($value) > 64 || !\is_string($choiceLabel) || '' === trim($choiceLabel) || mb_strlen($choiceLabel) > 80) {
                    throw new InvalidPluginException('Champ "settings.choices" invalide : {value, label} attendu.');
                }
                $choices[] = ['value' => $value, 'label' => $choiceLabel];
            }
        } elseif (isset($data['choices'])) {
            throw new InvalidPluginException('Champ "settings.choices" réservé au type "choice".');
        }

        $setting = new self($code, $label, $description, $type, $required, null, $choices, \is_int($min) ? $min : null, \is_int($max) ? $max : null, $maxLength);
        if (\array_key_exists('default', $data)) {
            if (PluginSettingType::Secret === $type) {
                throw new InvalidPluginException('Un réglage "secret" n’a pas de valeur par défaut.');
            }
            $default = $setting->normalize($data['default']);
            $setting = new self($code, $label, $description, $type, $required, $default, $choices, $setting->min, $setting->max, $maxLength);
        }

        return $setting;
    }
}
