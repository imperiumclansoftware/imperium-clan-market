<?php

declare(strict_types=1);

namespace App\Package;

use Composer\Semver\VersionParser;

/**
 * Copie de imperium-clan-central (src/Plugin) : le market applique les mêmes règles que les instances.
 * À extraire dans un paquet commun (SDK) — garder les deux copies synchronisées d’ici là.
 *
 * Manifeste `plugin.json` d'un paquet, validé strictement : tout champ inattendu ou mal formé
 * fait refuser le paquet. Voir docs/plugins/manifest.md.
 */
final readonly class PluginManifest
{
    public const int SCHEMA = 1;
    public const string ID_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*\.[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/';
    public const string VERSION_PATTERN = '/^(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})(?:-[0-9A-Za-z]+(?:\.[0-9A-Za-z]+)*)?$/';
    private const string NAMESPACE_PATTERN = '/^Plugin\\\\[A-Z][A-Za-z0-9]{0,39}\\\\[A-Z][A-Za-z0-9]{0,39}\\\\$/';
    private const string CLASS_SUFFIX_PATTERN = '/^[A-Z][A-Za-z0-9]{0,63}$/';
    private const string ASSET_PATH_PATTERN = '/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*\.json$/';
    private const string EXPOSED_MODULE_PATTERN = '/^\.\/[A-Za-z0-9_-]{1,64}$/';
    private const string ROUTE_PATH_PATTERN = '/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?$/';
    private const string PERMISSION_PATTERN = '/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/';
    private const string ICON_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';
    public const int MAX_DEPENDENCIES = 10;

    /**
     * @param list<PluginMenuItem>   $menu
     * @param list<PluginPermission> $permissions
     */
    private function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $description,
        public string $vendor,
        public string $coreConstraint,
        public ?string $backendNamespace,
        public ?string $backendBundle,
        public ?string $frontendRemoteEntry,
        public ?string $frontendExposedModule,
        public array $menu,
        public array $permissions = [],
        public PluginType $type = PluginType::Feature,
        /** @var list<PluginRole> */
        public array $roles = [],
        /** @var list<PluginSetting> */
        public array $settings = [],
        /** Module exposé par le remote qui exporte les composants des widgets (ex. "./widgets") */
        public ?string $frontendWidgetsModule = null,
        /** @var list<PluginWidget> */
        public array $widgets = [],
        /** @var array<string, string> plugins requis : identifiant → contrainte de version (cœur ≥ 0.1.3) */
        public array $dependencies = [],
    ) {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path) || filesize($path) > 64 * 1024) {
            throw new InvalidPluginException('plugin.json absent ou trop volumineux.');
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidPluginException('plugin.json n\'est pas un JSON valide.');
        }

        return self::fromArray(\is_array($data) ? $data : []);
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        self::onlyKeys($data, ['schema', 'id', 'name', 'version', 'description', 'vendor', 'core', 'type', 'backend', 'frontend', 'permissions', 'roles', 'settings', 'dependencies'], 'plugin.json');

        if (self::SCHEMA !== ($data['schema'] ?? null)) {
            throw new InvalidPluginException(\sprintf('Champ "schema" : seule la valeur %d est prise en charge.', self::SCHEMA));
        }

        $id = self::string($data, 'id', 64);
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw new InvalidPluginException('Champ "id" invalide : format attendu "editeur.nom" (minuscules, chiffres, tirets).');
        }

        $version = self::string($data, 'version', 32);
        if (1 !== preg_match(self::VERSION_PATTERN, $version)) {
            throw new InvalidPluginException('Champ "version" invalide : version sémantique attendue (ex. 1.2.0).');
        }

        $core = self::string($data, 'core', 64);
        try {
            (new VersionParser())->parseConstraints($core);
        } catch (\UnexpectedValueException) {
            throw new InvalidPluginException('Champ "core" invalide : contrainte de version attendue (ex. ^0.1).');
        }

        [$namespace, $bundle] = self::backend($data['backend'] ?? null);
        $permissions = self::permissions($data['permissions'] ?? []);
        [$remoteEntry, $exposedModule, $menu, $widgetsModule, $widgets] = self::frontend($data['frontend'] ?? null, $permissions);

        if (null === $namespace && null === $remoteEntry) {
            throw new InvalidPluginException('Le plugin doit déclarer une partie "backend", "frontend" ou les deux.');
        }

        $rawType = $data['type'] ?? PluginType::Feature->value;
        $type = \is_string($rawType) ? PluginType::tryFrom($rawType) : null;
        if (null === $type) {
            throw new InvalidPluginException('Champ "type" invalide : "feature", "service" ou "admin".');
        }
        // Un plugin de service n'a pas de pages ; il peut fournir des widgets de tableau de bord (cœur ≥ 0.1.2).
        if (PluginType::Service === $type && null !== $remoteEntry && ([] !== $menu || [] === $widgets)) {
            throw new InvalidPluginException('Un plugin de type "service" n’a pas de pages : sa partie "frontend" ne sert qu’à des widgets.');
        }
        if (PluginType::Admin === $type) {
            if ([] === $menu) {
                throw new InvalidPluginException('Un plugin de type "admin" déclare au moins une page dans "frontend.menu".');
            }
            foreach ($menu as $item) {
                if (null === $item->permission) {
                    throw new InvalidPluginException('Chaque page d’un plugin de type "admin" exige un droit ("frontend.menu.permission").');
                }
            }
        }

        return new self(
            $id,
            self::string($data, 'name', 80),
            $version,
            self::string($data, 'description', 500, required: false),
            self::string($data, 'vendor', 80),
            $core,
            $namespace,
            $bundle,
            $remoteEntry,
            $exposedModule,
            $menu,
            array_values($permissions),
            $type,
            self::roles($data['roles'] ?? [], $permissions),
            self::settings($data['settings'] ?? []),
            $widgetsModule,
            $widgets,
            self::parseDependencies($data['dependencies'] ?? [], $id),
        );
    }

    /**
     * Plugins requis : {"editeur.nom": "^1.2"}. Chacun doit être installé, activé et dans une version compatible
     * pour que ce plugin soit installé ou activé (voir l'ADR 0010 d'Imperium Clan Central).
     *
     * @return array<string, string>
     */
    public static function parseDependencies(mixed $dependencies, string $id): array
    {
        if ([] === $dependencies) {
            return [];
        }
        if (!\is_array($dependencies) || array_is_list($dependencies) || \count($dependencies) > self::MAX_DEPENDENCIES) {
            throw new InvalidPluginException(\sprintf('Champ "dependencies" invalide : objet {"editeur.nom": "contrainte"} de %d plugins au plus.', self::MAX_DEPENDENCIES));
        }
        $result = [];
        foreach ($dependencies as $dependency => $constraint) {
            $dependency = (string) $dependency;
            if (1 !== preg_match(self::ID_PATTERN, $dependency) || \strlen($dependency) > 64) {
                throw new InvalidPluginException(\sprintf('Champ "dependencies" : identifiant de plugin invalide (%s).', mb_substr($dependency, 0, 64)));
            }
            if ($dependency === $id) {
                throw new InvalidPluginException('Champ "dependencies" : un plugin ne peut pas dépendre de lui-même.');
            }
            if (!\is_string($constraint) || '' === trim($constraint) || \strlen($constraint) > 64) {
                throw new InvalidPluginException(\sprintf('Champ "dependencies" : contrainte de version invalide pour %s (ex. ^1.2).', $dependency));
            }
            try {
                (new VersionParser())->parseConstraints($constraint);
            } catch (\UnexpectedValueException) {
                throw new InvalidPluginException(\sprintf('Champ "dependencies" : contrainte de version invalide pour %s (ex. ^1.2).', $dependency));
            }
            $result[$dependency] = $constraint;
        }
        ksort($result);

        return $result;
    }

    /** @return list<PluginSetting> */
    private static function settings(mixed $settings): array
    {
        if (!\is_array($settings) || !array_is_list($settings) || \count($settings) > 30) {
            throw new InvalidPluginException('Champ "settings" invalide : liste de 30 réglages au plus.');
        }
        $result = [];
        foreach ($settings as $setting) {
            if (!\is_array($setting)) {
                throw new InvalidPluginException('Entrée de "settings" invalide.');
            }
            $parsed = PluginSetting::fromArray($setting);
            if (isset($result[$parsed->code])) {
                throw new InvalidPluginException('Champ "settings.code" en double.');
            }
            $result[$parsed->code] = $parsed;
        }

        return array_values($result);
    }

    /** Code complet d'un rôle du plugin. */
    public function roleCode(string $relativeCode): string
    {
        return $this->id.'.'.$relativeCode;
    }

    /**
     * @param array<string, PluginPermission> $permissions
     *
     * @return list<PluginRole>
     */
    private static function roles(mixed $roles, array $permissions): array
    {
        if (!\is_array($roles) || !array_is_list($roles) || \count($roles) > 20) {
            throw new InvalidPluginException('Champ "roles" invalide : liste de 20 rôles au plus.');
        }
        $result = [];
        foreach ($roles as $role) {
            if (!\is_array($role)) {
                throw new InvalidPluginException('Entrée de "roles" invalide.');
            }
            self::onlyKeys($role, ['code', 'name', 'description', 'permissions'], 'roles');
            $code = self::string($role, 'code', 40);
            if (1 !== preg_match('/^[a-z][a-z0-9-]*$/', $code) || isset($result[$code])) {
                throw new InvalidPluginException('Champ "roles.code" invalide ou en double (ex. "reader").');
            }
            $granted = $role['permissions'] ?? [];
            if (!\is_array($granted) || !array_is_list($granted) || \count($granted) > 50) {
                throw new InvalidPluginException('Champ "roles.permissions" invalide : liste de codes de droits du plugin.');
            }
            $codes = [];
            foreach ($granted as $permission) {
                if (!\is_string($permission) || !isset($permissions[$permission])) {
                    throw new InvalidPluginException('Champ "roles.permissions" : droit non déclaré dans "permissions".');
                }
                $codes[] = $permission;
            }
            $result[$code] = new PluginRole($code, self::string($role, 'name', 80), self::string($role, 'description', 300, required: false), array_values(array_unique($codes)));
        }

        return array_values($result);
    }

    /** Code complet d'un droit du plugin, tel que vérifié par #[IsGranted]. */
    public function permissionCode(string $relativeCode): string
    {
        return $this->id.'.'.$relativeCode;
    }

    /** @return array<string, PluginPermission> code relatif → droit */
    private static function permissions(mixed $permissions): array
    {
        if (!\is_array($permissions) || !array_is_list($permissions) || \count($permissions) > 50) {
            throw new InvalidPluginException('Champ "permissions" invalide : liste de 50 droits au plus.');
        }
        $result = [];
        foreach ($permissions as $permission) {
            if (!\is_array($permission)) {
                throw new InvalidPluginException('Entrée de "permissions" invalide.');
            }
            self::onlyKeys($permission, ['code', 'label', 'description'], 'permissions');
            $code = self::string($permission, 'code', 64);
            if (1 !== preg_match(self::PERMISSION_PATTERN, $code) || isset($result[$code])) {
                throw new InvalidPluginException('Champ "permissions.code" invalide ou en double (ex. "greetings.create").');
            }
            $result[$code] = new PluginPermission($code, self::string($permission, 'label', 120), self::string($permission, 'description', 300, required: false));
        }

        return $result;
    }

    /** Identifiant utilisable dans un nom de service, de route ou de mapping Doctrine. */
    public static function slug(string $id): string
    {
        return str_replace(['.', '-'], '_', $id);
    }

    /** @return array{?string, ?string} */
    private static function backend(mixed $backend): array
    {
        if (null === $backend) {
            return [null, null];
        }
        if (!\is_array($backend)) {
            throw new InvalidPluginException('Champ "backend" invalide.');
        }
        self::onlyKeys($backend, ['namespace', 'bundle'], 'backend');

        $namespace = self::string($backend, 'namespace', 100);
        if (1 !== preg_match(self::NAMESPACE_PATTERN, $namespace)) {
            throw new InvalidPluginException('Champ "backend.namespace" invalide : format attendu "Plugin\\Editeur\\Nom\\".');
        }

        $bundle = self::string($backend, 'bundle', 170);
        $suffix = str_starts_with($bundle, $namespace) ? substr($bundle, \strlen($namespace)) : '';
        if (1 !== preg_match(self::CLASS_SUFFIX_PATTERN, $suffix)) {
            throw new InvalidPluginException('Champ "backend.bundle" invalide : classe attendue directement dans backend.namespace.');
        }

        return [$namespace, $bundle];
    }

    /**
     * @param array<string, PluginPermission> $permissions
     *
     * @return array{?string, ?string, list<PluginMenuItem>, ?string, list<PluginWidget>}
     */
    private static function frontend(mixed $frontend, array $permissions): array
    {
        if (null === $frontend) {
            return [null, null, [], null, []];
        }
        if (!\is_array($frontend)) {
            throw new InvalidPluginException('Champ "frontend" invalide.');
        }
        self::onlyKeys($frontend, ['remoteEntry', 'exposedModule', 'menu', 'widgetsModule', 'widgets'], 'frontend');

        $remoteEntry = self::string($frontend, 'remoteEntry', 200);
        if (1 !== preg_match(self::ASSET_PATH_PATTERN, $remoteEntry)) {
            throw new InvalidPluginException('Champ "frontend.remoteEntry" invalide : chemin relatif vers un fichier .json attendu.');
        }

        // Module des pages : facultatif pour un remote qui ne fournit que des widgets (aucune entrée de menu).
        $exposedModule = isset($frontend['exposedModule']) || [] !== ($frontend['menu'] ?? []) ? self::string($frontend, 'exposedModule', 66) : null;
        if (null !== $exposedModule && 1 !== preg_match(self::EXPOSED_MODULE_PATTERN, $exposedModule)) {
            throw new InvalidPluginException('Champ "frontend.exposedModule" invalide (ex. "./routes").');
        }

        $menu = [];
        $items = $frontend['menu'] ?? [];
        if (!\is_array($items) || !array_is_list($items) || \count($items) > 10) {
            throw new InvalidPluginException('Champ "frontend.menu" invalide : liste de 10 entrées au plus.');
        }
        foreach ($items as $item) {
            if (!\is_array($item)) {
                throw new InvalidPluginException('Entrée de "frontend.menu" invalide.');
            }
            self::onlyKeys($item, ['label', 'path', 'icon', 'permission'], 'frontend.menu');
            $path = self::string($item, 'path', 100, required: false);
            if (1 !== preg_match(self::ROUTE_PATH_PATTERN, $path)) {
                throw new InvalidPluginException('Champ "frontend.menu.path" invalide : segments en minuscules séparés par "/".');
            }
            $icon = self::string($item, 'icon', 40, required: false);
            if ('' !== $icon && 1 !== preg_match(self::ICON_PATTERN, $icon)) {
                throw new InvalidPluginException('Champ "frontend.menu.icon" invalide (nom d’icône Lucide, ex. "calendar").');
            }
            $permission = self::string($item, 'permission', 64, required: false);
            if ('' !== $permission && !isset($permissions[$permission])) {
                throw new InvalidPluginException('Champ "frontend.menu.permission" : droit non déclaré dans "permissions".');
            }
            $menu[] = new PluginMenuItem(self::string($item, 'label', 40), $path, '' === $icon ? null : $icon, '' === $permission ? null : $permission);
        }

        [$widgetsModule, $widgets] = self::widgets($frontend, $permissions);
        if (null === $exposedModule && [] === $widgets) {
            throw new InvalidPluginException('Champ "frontend.exposedModule" invalide (ex. "./routes").');
        }

        return [$remoteEntry, $exposedModule, $menu, $widgetsModule, $widgets];
    }

    /**
     * @param array<mixed>                    $frontend
     * @param array<string, PluginPermission> $permissions
     *
     * @return array{?string, list<PluginWidget>}
     */
    private static function widgets(array $frontend, array $permissions): array
    {
        $items = $frontend['widgets'] ?? [];
        if (!\is_array($items) || !array_is_list($items) || \count($items) > 10) {
            throw new InvalidPluginException('Champ "frontend.widgets" invalide : liste de 10 widgets au plus.');
        }
        if ([] === $items) {
            return [null, []];
        }
        $module = self::string($frontend, 'widgetsModule', 66);
        if (1 !== preg_match(self::EXPOSED_MODULE_PATTERN, $module)) {
            throw new InvalidPluginException('Champ "frontend.widgetsModule" invalide (ex. "./widgets").');
        }
        $size = static fn (mixed $v): ?int => \is_int($v) && $v >= 1 && $v <= 12 ? $v : null;
        $widgets = [];
        foreach ($items as $item) {
            if (!\is_array($item)) {
                throw new InvalidPluginException('Entrée de "frontend.widgets" invalide.');
            }
            self::onlyKeys($item, ['code', 'title', 'description', 'icon', 'permission', 'defaultSize', 'minW', 'minH', 'maxW', 'maxH', 'maxInstances'], 'frontend.widgets');
            $code = self::string($item, 'code', 40);
            if (1 !== preg_match(PluginWidget::CODE_PATTERN, $code) || isset($widgets[$code])) {
                throw new InvalidPluginException('Champ "frontend.widgets.code" invalide ou en double (ex. "trending").');
            }
            $icon = self::string($item, 'icon', 40, required: false);
            if ('' !== $icon && 1 !== preg_match(self::ICON_PATTERN, $icon)) {
                throw new InvalidPluginException('Champ "frontend.widgets.icon" invalide (nom d’icône Lucide).');
            }
            $permission = self::string($item, 'permission', 64, required: false);
            if ('' !== $permission && !isset($permissions[$permission])) {
                throw new InvalidPluginException('Champ "frontend.widgets.permission" : droit non déclaré dans "permissions".');
            }
            $default = $item['defaultSize'] ?? null;
            $w = \is_array($default) ? $size($default['w'] ?? null) : null;
            $h = \is_array($default) ? $size($default['h'] ?? null) : null;
            $bounds = [];
            foreach (['minW', 'minH', 'maxW', 'maxH'] as $key) {
                $bounds[$key] = isset($item[$key]) ? ($size($item[$key]) ?? throw new InvalidPluginException('Champ "frontend.widgets" : tailles entre 1 et 12.')) : null;
            }
            $maxInstances = $item['maxInstances'] ?? null;
            if (null === $w || null === $h || (null !== $maxInstances && (!\is_int($maxInstances) || $maxInstances < 1 || $maxInstances > 10))) {
                throw new InvalidPluginException('Champ "frontend.widgets" : defaultSize {w, h} entre 1 et 12, maxInstances entre 1 et 10.');
            }
            $widgets[$code] = new PluginWidget(
                $code, self::string($item, 'title', 80), self::string($item, 'description', 300, required: false), '' === $icon ? null : $icon,
                '' === $permission ? null : $permission, ['w' => $w, 'h' => $h], $bounds['minW'], $bounds['minH'], $bounds['maxW'], $bounds['maxH'],
                \is_int($maxInstances) ? $maxInstances : null,
            );
        }

        return [$module, array_values($widgets)];
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $allowed
     */
    private static function onlyKeys(array $data, array $allowed, string $context): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($data)), $allowed);
        if ([] !== $unknown) {
            throw new InvalidPluginException(\sprintf('Champ(s) inconnu(s) dans %s : %s.', $context, implode(', ', \array_slice($unknown, 0, 5))));
        }
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $key, int $maxLength, bool $required = true): string
    {
        $value = $data[$key] ?? ($required ? null : '');
        if (!\is_string($value) || ($required && '' === trim($value)) || mb_strlen($value) > $maxLength
            || 1 === preg_match('/[\x00-\x1F\x7F]/u', $value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidPluginException(\sprintf('Champ "%s" manquant ou invalide (%d caractères au plus).', $key, $maxLength));
        }

        return $value;
    }
}
