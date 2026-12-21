<?php

return [
    'guard' => 'web',

    'actions' => [
        'view' => 'Ver',
        'create' => 'Crear',
        'update' => 'Modificar',
        'delete' => 'Eliminar',
    ],

    'groups' => [
        'users' => [
            'label' => 'Usuarios y acceso',
            'icon' => 'heroicon-o-users',
            'resources' => [
                'users' => [
                    'label' => 'Usuarios',
                ],
                'roles' => [
                    'label' => 'Roles',
                ],
                'statuses' => [
                    'label' => 'Estados de usuario',
                ],
                'member-procedures' => [
                    'label' => 'Procedimientos de miembros',
                    'actions' => [
                        'view' => 'Ver procedimientos',
                        'create' => 'Iniciar procedimientos',
                        'update' => 'Ejecutar y completar pasos',
                    ],
                ],
                'member-procedure-settings' => [
                    'label' => 'Configuración de procedimientos',
                    'actions' => [
                        'view' => 'Ver configuración',
                        'update' => 'Modificar configuración',
                    ],
                ],
                'task-area' => [
                    'label' => 'Área de tareas',
                    'actions' => [
                        'access' => 'Acceso y gestión del tablero de tareas',
                    ],
                ],
            ],
        ],

        'recruitment' => [
            'label' => 'Área de tutores',
            'icon' => 'heroicon-o-academic-cap',
            'resources' => [
                'recruitment-area' => [
                    'label' => 'Área de tutores',
                    'actions' => [
                        'access' => 'Acceso a área de tutores',
                        'assign' => 'Se puede asignar reclutas',
                    ],
                ],
                'recruitment-applications' => [
                    'label' => 'Gestión de alistados',
                    'actions' => [
                        'manage' => 'Gestión de alistados',
                    ],
                ],
                'recruitment-form' => [
                    'label' => 'Formulario de alistamiento',
                    'actions' => [
                        'manage' => 'Gestionar formulario de alistamiento',
                    ],
                ],
            ],
        ],

        'metopas' => [
            'label' => 'Metopas y promociones',
            'icon' => 'heroicon-o-trophy',
            'resources' => [
                'metopas' => [
                    'label' => 'Metopas',
                ],
                'user-metopas' => [
                    'label' => 'Asignación de metopas',
                ],
                'veterancy-settings' => [
                    'label' => 'Veteranías e historial de actividad',
                    'actions' => [
                        'view' => 'Ver veteranías',
                        'update' => 'Configurar, importar y aprobar veteranías',
                    ],
                ],
                'promos' => [
                    'label' => 'Promociones',
                ],
            ],
        ],

        'activities' => [
            'label' => 'Actividades',
            'icon' => 'heroicon-o-map',
            'resources' => [
                'campaigns' => [
                    'label' => 'Campañas',
                ],
                'campaign-aars' => [
                    'label' => 'AAR de campañas',
                    'actions' => [
                        'manage' => 'Editar cualquier AAR (migración / excepción)',
                    ],
                ],
                'activities' => [
                    'label' => 'Actividades',
                    'scope' => 'activity_type',
                ],
                'activity-days' => [
                    'label' => 'Días de actividad',
                ],
                'activity-types' => [
                    'label' => 'Tipos de actividad',
                ],
                'activity-statuses' => [
                    'label' => 'Estados de actividad',
                ],
                'periods' => [
                    'label' => 'Periodos',
                ],
            ],
        ],

        'events' => [
            'label' => 'Eventos',
            'icon' => 'heroicon-o-calendar-days',

            'resources' => [
                'events' => [
                    'label' => 'Eventos',
                    'scope' => 'activity_type',
                ],

                'event-comments' => [
                    'label' => 'Comentarios de eventos',
                ],

                'event-results' => [
                    'label' => 'Resultados de eventos',
                ],

                'event-statuses' => [
                    'label' => 'Estados de eventos',
                ],

                'orbat' => [
                    'label' => 'Nicknames de aliados',
                    'actions' => [
                        'edit_ally_names' => 'Editar nick de aliados',
                    ],
                ],

                'orbat-markings' => [
                    'label' => 'Numeraciones y colores del ORBAT',
                    'actions' => [
                        'edit' => 'Editar numeraciones y colores',
                    ],
                ],

                'event-orbat' => [
                    'label' => 'ORBAT',
                    'scope' => 'activity_type',
                    'actions' => [
                    ],
                ],

                'event-calendar' => [
                    'label' => 'Calendario de eventos',
                    'actions' => [
                        'view' => 'Ver calendario',
                        'reserve' => 'Reservar fechas',
                        'manage' => 'Editor del calendario',
                    ],
                ],
            ],
        ],

        'organization' => [
            'label' => 'Organización militar',
            'icon' => 'heroicon-o-shield-check',
            'resources' => [
                'countries' => [
                    'label' => 'Países',
                ],
                'armies' => [
                    'label' => 'Ejércitos',
                ],
                'factions' => [
                    'label' => 'Facciones',
                ],
                'allies' => [
                    'label' => 'Aliados',
                ],
                'sides' => [
                    'label' => 'Bandos',
                ],
                'sqa-groups' => [
                    'label' => 'Grupos SQA',
                ],
            ],
        ],

        'game-configuration' => [
            'label' => 'Juego y configuración',
            'icon' => 'heroicon-o-cog-6-tooth',
            'resources' => [
                'platforms' => [
                    'label' => 'Plataformas',
                ],
                'game-maps' => [
                    'label' => 'Mapas',
                ],
                'addons' => [
                    'label' => 'Addons',
                ],
                'addon-presets' => [
                    'label' => 'Presets de addons',
                ],
                'slot-types' => [
                    'label' => 'Tipos de slot',
                ],
                'radio-models' => [
                    'label' => 'Modelos de radio',
                ],
            ],
        ],

        'streaming' => [
            'label' => 'Streaming',
            'icon' => 'heroicon-o-video-camera',
            'resources' => [
                'streams' => [
                    'label' => 'Streams',
                ],
                'streamers' => [
                    'label' => 'Streamers',
                ],
            ],
        ],


        'community' => [
            'label' => 'Comunidad',
            'icon' => 'heroicon-o-chat-bubble-left-right',
            'resources' => [
                'community-forum-categories' => [
                    'label' => 'Categorías del foro',
                ],

                'raffles' => [
                    'label' => 'Sorteos',
                    'actions' => [
                        'manage' => 'Gestionar sorteos y girar la ruleta',
                    ],
                ],

                'community-roulette' => [
                    'label' => 'Ruleta de responsabilidad',
                    'actions' => [
                        'manage' => 'Crear, preparar, girar y cerrar salas',
                    ],
                ],

                'community-roulette-phrases' => [
                    'label' => 'Frases de la ruleta',
                ],

            ],
        ],

        'treasury' => [
            'label' => 'Tesorería',
            'icon' => 'heroicon-o-banknotes',
            'resources' => [
                'treasury-settings' => [
                    'label' => 'Panel de Tesorería',
                    'actions' => [
                        'view' => 'Ver panel de Tesorería',
                        'update' => 'Modificar configuración de Tesorería',
                        'sync' => 'Probar conexión y ejecutar sincronizaciones',
                        'register-payments' => 'Marcar pago de cuota',
                    ],
                ],
            ],
        ],

        'system' => [
            'label' => 'Sistema',
            'icon' => 'heroicon-o-command-line',
            'resources' => [
                'pages' => [
                    'label' => 'Páginas',
                ],

                'homepage-settings' => [
                    'label' => 'Configuración de portada',
                ],
                'public-navigation' => [
                    'label' => 'Navegación pública',
                ],
                'infrastructure-settings' => [
                    'label' => 'Infraestructura',
                ],
                'odin' => [
                    'label' => 'ODIN',
                    'actions' => [
                        'import' => 'Importar grabaciones',
                        'manage-visibility' => 'Gestionar visibilidad de grabaciones',
                        'view-global' => 'Ver grabaciones ODIN sin niebla de guerra',
                    ],
                ],
                'game-servers' => [
                    'label' => 'Gestión de servidores',
                    'actions' => [
                        'view' => 'Ver panel de servidores',
                        'launch' => 'Lanzar operativos y arrancar academias',
                        'stop' => 'Parar, reiniciar y configurar servidores',
                        'logs' => 'Ver logs de los servidores',
                    ],
                ],
                'homepage-news' => [
                    'label' => 'Noticias de portada',
                ],
                'changelog' => [
                    'label' => 'Changelog',
                ],
                'contact-submissions' => [
                    'label' => 'Contacto web',
                    'actions' => [
                        'view' => 'Ver',
                        'update' => 'Marcar / gestionar',
                        'delete' => 'Eliminar',
                    ],
                ],

                /*
                 * El registro de actividad debería ser de solo lectura.
                 * Añade "delete" si realmente quieres permitir eliminar logs.
                 */
                'notification-rules' => [
                    'label' => 'Notificaciones',
                    'actions' => [
                        'view' => 'Ver configuración de notificaciones',
                        'update' => 'Cambiar notificaciones y antigüedad',
                    ],
                ],
                'audit-log' => [
                    'label' => 'Registro de auditoría',
                    'actions' => [
                        'view',
                    ],
                ],
            ],
        ],
    ],
];
