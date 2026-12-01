<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Catálogo de permisos del panel (Avance 07).
 *
 * Cada módulo agrupa recursos (Colores, Contratos, ...) y cada recurso tiene acciones: ver, crear, editar y eliminar
 * más las propias de algunos recursos (gestionar imágenes, ver el mapa, aprobar...). Un permiso es «recurso.acción»
 * (colors.view, vehicles.manage-images) y está VINCULADO A LAS RUTAS: el middleware «permission» busca en este catálogo
 * qué permisos abren la ruta que se pide y rechaza al usuario que no tiene ninguno. Una ruta del panel que no figure
 * aquí se rechaza (salvo las abiertas), así que un módulo nuevo sin permisos no queda público por descuido.
 *
 * Reglas del catálogo:
 *  - «Ver» es el requisito de las demás acciones del recurso: sin ver el listado no se puede crear ni editar.
 *  - Las rutas auxiliares de un formulario (validación en vivo, buscador de personal...) se abren con el permiso de
 *    quien las usa, para que un perfil no necesite «Ver personal» solo por poder elegir a una persona.
 */
final class Permissions
{
    /** Acciones estándar de un recurso: etiqueta, icono y sufijos de las rutas «resource» que abre cada una. */
    public const ACTIONS = [
        'view' => ['label' => 'Ver', 'icon' => 'bi-eye', 'routes' => ['index', 'show']],
        'create' => ['label' => 'Crear', 'icon' => 'bi-plus-lg', 'routes' => ['create', 'store']],
        'edit' => ['label' => 'Editar', 'icon' => 'bi-pencil', 'routes' => ['edit', 'update']],
        'delete' => ['label' => 'Eliminar', 'icon' => 'bi-trash3', 'routes' => ['destroy']],
    ];

    /** Rutas del panel que cualquier cuenta con acceso puede abrir (la portada con sus accesos directos). */
    private const OPEN_ROUTES = ['admin.index'];

    /**
     * Rutas de consulta que usan varios módulos (los buscadores de los formularios y filtros): se abren con «Ver»
     * de cualquiera de ellos. Basta «Ver» porque es requisito de crear y editar.
     */
    private const LOOKUPS = [
        'admin.personnel.search' => [
            'employees.view', 'contracts.view', 'attendances.view', 'vacations.view',
            'employeegroups.view', 'scheduling.view', 'scheduling-changes.view',
        ],
        'admin.brands.models' => ['brands.view', 'brandmodels.view', 'vehicles.view'],
        'admin.ubigeo.provinces' => ['zones.view'],
        'admin.ubigeo.districts' => ['zones.view'],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $modules = null;

    /** @var array<string, array<int, string>>|null */
    private static ?array $routeMap = null;

    /**
     * Catálogo listo para mostrar: módulos con sus recursos; cada recurso trae «cells» (acción estándar => permiso o
     * null si no aplica, p. ej. los contratos no se eliminan) y «extras» (permisos propios del recurso).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function modules(): array
    {
        if (self::$modules !== null) {
            return self::$modules;
        }

        $modules = [];

        foreach (self::catalog() as $moduleKey => $module) {
            $resources = [];

            foreach ($module['resources'] as $resourceKey => $resource) {
                $actions = $resource['actions'] ?? array_keys(self::ACTIONS);
                $cells = [];

                foreach (array_keys(self::ACTIONS) as $action) {
                    $cells[$action] = in_array($action, $actions, true) ? $resourceKey . '.' . $action : null;
                }

                $extras = [];
                foreach ($resource['extras'] ?? [] as $extraKey => $extra) {
                    $extras[$resourceKey . '.' . $extraKey] = $extra['label'];
                }

                $resources[$resourceKey] = [
                    'key' => $resourceKey,
                    'label' => $resource['label'],
                    'icon' => $resource['icon'],
                    'cells' => $cells,
                    'extras' => $extras,
                ];
            }

            $modules[$moduleKey] = [
                'key' => $moduleKey,
                'label' => $module['label'],
                'icon' => $module['icon'],
                'description' => $module['description'],
                'resources' => $resources,
            ];
        }

        return self::$modules = $modules;
    }

    /** Todos los permisos del catálogo. @return array<int, string> */
    public static function all(): array
    {
        return self::keysOf(self::modules());
    }

    /** Permisos de un módulo (o de un recurso con «resource»). @return array<int, string> */
    public static function keysIn(string $module, ?string $resource = null): array
    {
        $modules = self::modules();
        $scope = $resource ? array_intersect_key($modules[$module]['resources'], [$resource => 1]) : $modules[$module]['resources'];

        return self::keysOf([['resources' => $scope]]);
    }

    /** Los permisos de «Ver» de todo el catálogo. @return array<int, string> */
    public static function viewKeys(): array
    {
        return array_values(array_filter(
            self::all(),
            fn (string $key) => str_ends_with($key, '.view')
        ));
    }

    public static function exists(string $key): bool
    {
        return in_array($key, self::all(), true);
    }

    /** Nombre legible de un permiso: «Ver · Colores». */
    public static function describe(string $key): string
    {
        foreach (self::modules() as $module) {
            foreach ($module['resources'] as $resource) {
                foreach ($resource['cells'] as $action => $cell) {
                    if ($cell === $key) {
                        return self::ACTIONS[$action]['label'] . ' · ' . $resource['label'];
                    }
                }

                if (isset($resource['extras'][$key])) {
                    return $resource['extras'][$key] . ' · ' . $resource['label'];
                }
            }
        }

        return $key;
    }

    /** Deja solo permisos que existen y sin repetir. @return array<int, string> */
    public static function known(array $keys): array
    {
        return array_values(array_intersect(self::all(), $keys));
    }

    /**
     * Al guardar: quien recibe crear, editar, eliminar o un permiso propio del recurso recibe también «Ver», porque
     * sin el listado no llega a esas pantallas. @return array<int, string>
     */
    public static function complete(array $keys): array
    {
        $keys = self::known($keys);

        foreach ($keys as $key) {
            $view = self::resourceOf($key) . '.view';

            if (! in_array($view, $keys, true) && self::exists($view)) {
                $keys[] = $view;
            }
        }

        return self::known($keys);
    }

    /** Al usar: se descartan los permisos de un recurso cuyo «Ver» no se tiene (p. ej. si se lo quitaron al perfil). */
    public static function prune(array $keys): array
    {
        return array_values(array_filter($keys, function (string $key) use ($keys) {
            $view = self::resourceOf($key) . '.view';

            return $key === $view || ! self::exists($view) || in_array($view, $keys, true);
        }));
    }

    public static function resourceOf(string $key): string
    {
        return explode('.', $key, 2)[0];
    }

    /** Clave del módulo al que pertenece un permiso. */
    public static function moduleOf(string $key): ?string
    {
        foreach (self::modules() as $moduleKey => $module) {
            if (array_key_exists(self::resourceOf($key), $module['resources'])) {
                return $moduleKey;
            }
        }

        return null;
    }

    /**
     * Permisos que abren una ruta (basta tener uno). Nulo si el catálogo no conoce la ruta: se rechaza.
     *
     * @return array<int, string>|null
     */
    public static function forRoute(string $route): ?array
    {
        return self::routeMap()[$route] ?? null;
    }

    /** Todas las rutas que el catálogo conoce con los permisos que las abren (para revisar que no se desfase). */
    public static function routes(): array
    {
        return self::routeMap();
    }

    public static function isOpenRoute(string $route): bool
    {
        return in_array($route, self::OPEN_ROUTES, true);
    }

    /** ¿Puede el usuario abrir esa ruta? Las rutas abiertas, sí; las que el catálogo no conoce, no. */
    public static function allows(?User $user, string $route): bool
    {
        if ($user === null) {
            return false;
        }

        if (self::isOpenRoute($route)) {
            return true;
        }

        $needed = self::forRoute($route);

        return $needed !== null && array_intersect($needed, $user->permissionKeys()) !== [];
    }

    /** Registra cada permiso como habilidad del Gate: @can('colors.view'), $user->can(...) y el filtro del menú. */
    public static function registerGates(): void
    {
        // Un administrador lo puede todo; quien no lo es depende de los permisos de su perfil y de los suyos.
        Gate::before(fn (User $user, string $ability) => self::exists($ability) && $user->isAdministrator() ? true : null);

        foreach (self::all() as $key) {
            Gate::define($key, fn (User $user) => in_array($key, $user->permissionKeys(), true));
        }
    }

    /**
     * Perfiles que se crean con el sistema (el profesor propone «administrador», «control de personal» y «gestión
     * vehicular»). Solo el primero es obligatorio: los demás se pueden editar y eliminar como cualquier perfil.
     *
     * @return array<string, array{description: string, admin: bool, permissions: array<int, string>}>
     */
    public static function defaultProfiles(): array
    {
        return [
            'Administrador' => [
                'description' => 'Acceso total al sistema. No se puede restringir.',
                'admin' => true,
                'permissions' => self::all(),
            ],
            'Gestión vehicular' => [
                'description' => 'Administra la flota: colores, marcas, modelos, tipos y vehículos.',
                'admin' => false,
                'permissions' => self::keysIn('fleet'),
            ],
            'Control de personal' => [
                'description' => 'Administra al personal: tipos, fichas, contratos, asistencias y vacaciones.',
                'admin' => false,
                'permissions' => self::keysIn('personnel'),
            ],
            'Programación y cambios' => [
                'description' => 'Programa los recorridos, atiende los cambios y monitorea el día.',
                'admin' => false,
                'permissions' => array_merge(
                    self::keysIn('scheduling'), self::keysIn('changes'), self::keysIn('monitoring')
                ),
            ],
            'Solo consulta' => [
                'description' => 'Puede ver todos los módulos, pero no crear, editar ni eliminar nada.',
                'admin' => false,
                'permissions' => self::viewKeys(),
            ],
        ];
    }

    /** @return array<string, array<int, string>> ruta => permisos que la abren */
    private static function routeMap(): array
    {
        if (self::$routeMap !== null) {
            return self::$routeMap;
        }

        $map = [];
        $add = function (string $route, string ...$keys) use (&$map) {
            $map[$route] = array_values(array_unique(array_merge($map[$route] ?? [], $keys)));
        };

        foreach (self::catalog() as $module) {
            foreach ($module['resources'] as $resourceKey => $resource) {
                $actions = $resource['actions'] ?? array_keys(self::ACTIONS);
                $prefix = $resource['prefix'] ?? null;

                foreach ($actions as $action) {
                    $key = $resourceKey . '.' . $action;

                    foreach ($prefix ? self::ACTIONS[$action]['routes'] : [] as $suffix) {
                        $add($prefix . '.' . $suffix, $key);
                    }

                    foreach ($resource['also'][$action] ?? [] as $route) {
                        $add($route, $key);
                    }
                }

                // Rutas que sirven a los formularios de alta y de edición (validación en vivo, vista previa).
                foreach ($resource['live'] ?? [] as $suffix) {
                    $add($prefix . '.' . $suffix, ...array_values(array_filter([
                        in_array('create', $actions, true) ? $resourceKey . '.create' : null,
                        in_array('edit', $actions, true) ? $resourceKey . '.edit' : null,
                    ])));
                }

                foreach ($resource['extras'] ?? [] as $extraKey => $extra) {
                    foreach ($extra['routes'] as $route) {
                        $add($route, $resourceKey . '.' . $extraKey);
                    }
                }
            }
        }

        foreach (self::LOOKUPS as $route => $keys) {
            $add($route, ...$keys);
        }

        return self::$routeMap = $map;
    }

    /** Permisos de un conjunto de módulos ya normalizados (con «cells» y «extras»). @return array<int, string> */
    private static function keysOf(array $modules): array
    {
        $keys = [];

        foreach ($modules as $module) {
            foreach ($module['resources'] as $resource) {
                foreach ($resource['cells'] as $cell) {
                    if ($cell) {
                        $keys[] = $cell;
                    }
                }

                array_push($keys, ...array_keys($resource['extras']));
            }
        }

        return $keys;
    }

    /**
     * Definición de los módulos. Cada recurso indica el prefijo de sus rutas («prefix»), las acciones que tiene
     * («actions», todas por defecto), rutas sueltas que abre una acción («also»), rutas de apoyo de sus formularios
     * («live») y permisos propios («extras»).
     *
     * @return array<string, array<string, mixed>>
     */
    private static function catalog(): array
    {
        return [
            'monitoring' => [
                'label' => 'Monitoreo', 'icon' => 'bi-speedometer2',
                'description' => 'Tablero del día, recorridos de los conductores (en vivo y su historial con la ruta), incidencias que reportan y comentarios de los vecinos.',
                'resources' => [
                    'dashboard' => [
                        'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'actions' => ['view'],
                        'also' => ['view' => ['admin.dashboard', 'admin.dashboard.data', 'admin.dashboard.show']],
                    ],
                    'tours' => [
                        'label' => 'Recorridos', 'icon' => 'bi-signpost-2', 'prefix' => 'admin.tours', 'actions' => ['view'],
                        'also' => ['view' => ['admin.tours.live', 'admin.tours.live.data', 'admin.tours.track']],
                    ],
                    'incidents' => [
                        'label' => 'Incidencias', 'icon' => 'bi-exclamation-triangle', 'prefix' => 'admin.incidents', 'actions' => ['view'],
                        'also' => ['view' => ['admin.incidents.photo']],
                    ],
                    'comments' => [
                        'label' => 'Comentarios', 'icon' => 'bi-chat-dots', 'actions' => ['view', 'edit'],
                        'also' => [
                            'view' => ['admin.comments.index', 'admin.comments.image'],
                            'edit' => ['admin.comments.status'],
                        ],
                    ],
                ],
            ],
            'fleet' => [
                'label' => 'Gestión de vehículos', 'icon' => 'bi-truck',
                'description' => 'Colores, marcas, modelos, tipos y vehículos de la flota.',
                'resources' => [
                    'colors' => ['label' => 'Colores', 'icon' => 'bi-palette2', 'prefix' => 'admin.vehiclecolors'],
                    'brands' => [
                        'label' => 'Marcas', 'icon' => 'bi-patch-check', 'prefix' => 'admin.brands',
                        'also' => ['view' => ['admin.brands.models']],
                    ],
                    'brandmodels' => ['label' => 'Modelos', 'icon' => 'bi-boxes', 'prefix' => 'admin.brandmodels'],
                    'vehicletypes' => ['label' => 'Tipos de vehículo', 'icon' => 'bi-diagram-3', 'prefix' => 'admin.vehicletypes'],
                    'vehicles' => [
                        'label' => 'Vehículos', 'icon' => 'bi-truck', 'prefix' => 'admin.vehicles',
                        'extras' => [
                            'manage-images' => [
                                'label' => 'Gestionar imágenes',
                                'routes' => ['admin.vehicles.images.index', 'admin.vehicles.images.sync'],
                            ],
                        ],
                    ],
                ],
            ],
            'personnel' => [
                'label' => 'Gestión de personal', 'icon' => 'bi-people',
                'description' => 'Tipos de personal, fichas, contratos, asistencias y vacaciones.',
                'resources' => [
                    'employeetypes' => ['label' => 'Tipos de personal', 'icon' => 'bi-person-gear', 'prefix' => 'admin.usertypes'],
                    'employees' => [
                        'label' => 'Personal', 'icon' => 'bi-person-vcard', 'prefix' => 'admin.personnel',
                        'live' => ['check'],
                    ],
                    'contracts' => [
                        'label' => 'Contratos', 'icon' => 'bi-file-earmark-text', 'prefix' => 'admin.contracts',
                        'actions' => ['view', 'create', 'edit'], // los contratos se desactivan, no se eliminan
                        'also' => ['edit' => ['admin.contracts.toggle']],
                        'live' => ['check'],
                    ],
                    'attendances' => [
                        'label' => 'Asistencias', 'icon' => 'bi-person-check', 'prefix' => 'admin.attendances',
                        'also' => ['create' => ['admin.dashboard.mark']], // marcar desde el detalle del dashboard
                        'live' => ['check', 'preview'],
                    ],
                    'vacations' => [
                        'label' => 'Vacaciones', 'icon' => 'bi-airplane', 'prefix' => 'admin.vacations',
                        'live' => ['check', 'preview'],
                        'extras' => [
                            'approve' => [
                                'label' => 'Aprobar o rechazar',
                                'routes' => ['admin.vacations.approve', 'admin.vacations.reject'],
                            ],
                        ],
                    ],
                ],
            ],
            'scheduling' => [
                'label' => 'Programación', 'icon' => 'bi-calendar-check',
                'description' => 'Turnos, zonas, feriados, grupos de personal y programación de recorridos.',
                'resources' => [
                    'shifts' => [
                        'label' => 'Turnos', 'icon' => 'bi-clock-history', 'prefix' => 'admin.schedules',
                        'live' => ['check'],
                    ],
                    'zones' => [
                        'label' => 'Zonas', 'icon' => 'bi-geo-alt', 'prefix' => 'admin.zones',
                        'live' => ['check'],
                        'extras' => ['map-view' => ['label' => 'Ver mapa de zonas', 'routes' => ['admin.zones.map']]],
                    ],
                    'holidays' => [
                        'label' => 'Feriados', 'icon' => 'bi-flag', 'prefix' => 'admin.holidays',
                        'actions' => ['view', 'create', 'edit', 'delete'],
                        'also' => ['create' => ['admin.holidays.load'], 'edit' => ['admin.holidays.toggle']],
                        'live' => ['check'],
                    ],
                    'employeegroups' => [
                        'label' => 'Grupos de personal', 'icon' => 'bi-people', 'prefix' => 'admin.staffgroups',
                        'live' => ['check'],
                    ],
                    'scheduling' => [
                        'label' => 'Programación', 'icon' => 'bi-calendar-check', 'prefix' => 'admin.programmings',
                        'also' => [
                            'create' => [
                                'admin.programmings.mass', 'admin.programmings.mass.store',
                                'admin.programmings.mass.holidays', 'admin.programmings.mass.validate',
                            ],
                        ],
                        'live' => ['validate'],
                        'extras' => ['finish' => ['label' => 'Finalizar recorridos', 'routes' => ['admin.programmings.finish']]],
                    ],
                ],
            ],
            'changes' => [
                'label' => 'Gestión de cambios', 'icon' => 'bi-arrow-left-right',
                'description' => 'Motivos de cambio y cambios hechos a las programaciones.',
                'resources' => [
                    'reasons' => [
                        'label' => 'Motivos', 'icon' => 'bi-chat-left-text', 'prefix' => 'admin.changereasons',
                        'live' => ['check'],
                    ],
                    'scheduling-changes' => [
                        'label' => 'Cambios de programación', 'icon' => 'bi-arrow-left-right', 'prefix' => 'admin.changes',
                        'actions' => ['view', 'create', 'delete'], // un cambio no se edita: se revierte (eliminar)
                        'also' => [
                            'create' => ['admin.changes.validate'],
                            'delete' => ['admin.changes.batch.destroy'],
                        ],
                    ],
                ],
            ],
            'users' => [
                'label' => 'Gestión de usuarios', 'icon' => 'bi-person-lock',
                'description' => 'Cuentas que usan el panel, sus perfiles y los permisos de cada una.',
                'resources' => [
                    'users' => [
                        'label' => 'Usuarios', 'icon' => 'bi-person-lock', 'prefix' => 'admin.users',
                        'live' => ['check'],
                        'extras' => [
                            'manage' => [
                                'label' => 'Gestionar permisos',
                                'routes' => ['admin.users.permissions', 'admin.users.permissions.update'],
                            ],
                        ],
                    ],
                    'profiles' => ['label' => 'Perfiles', 'icon' => 'bi-shield-check', 'prefix' => 'admin.profiles'],
                ],
            ],
        ];
    }
}
