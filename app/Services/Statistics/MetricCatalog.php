<?php

namespace App\Services\Statistics;

final class MetricCatalog
{
    /** [label, unit, source]. Only fixed, reviewed metrics can be used as criteria. */
    public const PLAYER = [
        'operations' => ['Actividades semanales inscritas', '', 'web'],
        'withdrawals' => ['Desapuntes voluntarios', '', 'web'],
        'late_withdrawals' => ['Desapuntes el mismo día', '', 'web'],
        'urgent_withdrawals' => ['Desapuntes desde -2 h hasta +24 h', '', 'web'],
        'withdrawal_rate' => ['Porcentaje de desapuntes', '%', 'web'],
        'slot_moves' => ['Cambios de slot', '', 'web'],
        'last_minute_signups' => ['Inscripciones desde 30 min antes del inicio', '', 'web'],
        'current_streak' => ['Racha actual de semanas con pleno', '', 'web'],
        'best_streak' => ['Récord de semanas consecutivas con pleno', '', 'web'],
        'edited_missions' => ['Misiones distintas editadas', '', 'web'],
        'courses_attended' => ['Inscripciones a cursos', '', 'web'],
        'students_slots' => ['Actividades en slot Alumno', '', 'web'],
        'courses_taught' => ['Actividades como instructor', '', 'web'],
        'hours' => ['Horas ODIN sumadas a inscritos', 'h', 'odin'],
        'hours_avg' => ['Horas medias por operativo', 'h', 'odin'],
        'walk_km' => ['Distancia a pie', 'km', 'odin'],
        'walk_avg' => ['Distancia media a pie', 'km', 'odin'],
        'unconscious' => ['Inconsciencias', '', 'odin'],
        'fractures' => ['Fracturas registradas', '', 'odin'],
        'unconscious_avg' => ['Media de inconsciencias (mínimo 3 grabaciones)', '', 'odin'],
        'fall' => ['Inconsciencias por caída (estimadas)', '', 'odin'],
        'explosion' => ['Inconsciencias por explosión (estimadas)', '', 'odin'],
        'friendly_unconscious' => ['Inconsciencias por fuego aliado (estimadas)', '', 'odin'],
        'no_unconscious' => ['Operativos sin inconsciencias registradas', '', 'odin'],
        'no_unconscious_streak' => ['Mayor racha personal sin inconsciencias', '', 'odin'],
        'no_unconscious_pct' => ['Porcentaje sin inconsciencias registradas', '%', 'odin'],
        'unconscious_minutes' => ['Tiempo inconsciente', 'min', 'odin'],
        'unconscious_avg_minutes' => ['Tiempo medio inconsciente', 'min', 'odin'],
        'unconscious_max_minutes' => ['Mayor tiempo inconsciente', 'min', 'odin'],
        'recoveries' => ['Recuperaciones de inconsciencia', '', 'odin'],
        'deaths' => ['Muertes registradas', '', 'odin'],
        'deaths_avg' => ['Media de muertes registradas', '', 'odin'],
        'friendly_hits' => ['Ráfagas contra otros jugadores', '', 'odin'],
        'friendly_received' => ['Ráfagas recibidas de otros jugadores', '', 'odin'],
        'friendly_kills' => ['Bajas aliadas provocadas', '', 'odin'],
        'friendly_deaths' => ['Muertes por fuego aliado', '', 'odin'],
        'friendly_avg' => ['Media de impactos aliados provocados', '', 'odin'],
        'friendly_received_avg' => ['Media de impactos aliados recibidos', '', 'odin'],
        'no_friendly' => ['Operativos sin impactos aliados provocados registrados', '', 'odin'],
        'at_launches' => ['Lanzamientos AT', '', 'odin'],
        'at_hits' => ['Impactos AT en vehículos o embarcaciones (estimados)', '', 'odin'],
        'at_misses' => ['Disparos AT sin impacto en vehículo o embarcación (estimados)', '', 'odin'],
        'at_vehicle_hits' => ['Impactos AT sobre vehículos terrestres o aeronaves en suelo (estimados)', '', 'odin'],
        'at_ground_aircraft_hits' => ['Impactos AT sobre aeronaves en suelo (estimados)', '', 'odin'],
        'at_ground_aircraft_destroyed' => ['Aeronaves en suelo destruidas con AT (estimadas)', '', 'odin'],
        'at_vehicle_destroyed' => ['Vehículos terrestres destruidos tras impacto AT (estimados)', '', 'odin'],
        'at_ship_hits' => ['Impactos AT sobre embarcaciones (estimados)', '', 'odin'],
        'at_ship_destroyed' => ['Embarcaciones destruidas tras impacto AT (estimadas)', '', 'odin'],
        'aa_launches' => ['Lanzamientos antiaéreos', '', 'odin'],
        'aa_hits' => ['Impactos AA sobre aeronaves en vuelo (estimados)', '', 'odin'],
        'aa_misses' => ['Disparos AA sin impacto en aeronave en vuelo (estimados)', '', 'odin'],
        'aa_accuracy' => ['Precisión antiaérea estimada', '%', 'odin'],
        'heli_hits' => ['Aeronaves en vuelo alcanzadas (estimadas)', '', 'odin'],
        'plane_hits' => ['Aviones o cazas alcanzados en vuelo (estimados)', '', 'odin'],
        'plane_destroyed' => ['Aviones o cazas derribados en vuelo (estimados)', '', 'odin'],
        'at_accuracy' => ['Precisión AT estimada', '%', 'odin'],
        'heli_destroyed' => ['Aeronaves hostiles derribadas en vuelo (estimadas)', '', 'odin'],
        'smoke' => ['Granadas de humo', '', 'odin'],
        'frag' => ['Granadas de fragmentación', '', 'odin'],
        'wounds' => ['Heridas registradas', '', 'odin'],
        'wounds_avg' => ['Media de heridas', '', 'odin'],
        'rescues' => ['Compañeros reanimados (sin telemetría aún)', '', 'pending'],
        'treatments' => ['Tratamientos a compañeros (sin telemetría aún)', '', 'pending'],
        'treatment_minutes' => ['Tiempo de asistencia médica (sin telemetría aún)', 'min', 'pending'],
    ];

    public const GENERAL = [
        'addons' => 'Addons más utilizados',
        'addons_unused' => 'Addons no utilizados (0 usos)',
        'maps' => 'Mapas más utilizados',
        'courses' => 'Cursos impartidos',
        'courses_month' => 'Cursos por mes',
        'courses_students' => 'Inscripciones por curso',
        'course_mean' => 'Media de inscritos por curso',
        'campaign_participants' => 'Participación por campaña',
        'editor_mean' => 'Media de inscritos por editor',
        'operation_duration' => 'Duración media registrada con ODIN',
        'longest_operations' => 'Operativos más largos registrados con ODIN',
    ];

    public static function playerOptions(): array
    {
        return array_map(static fn ($row) => $row[0], self::PLAYER);
    }

    /** Default seed definitions; editable, never reapplied to an existing badge. */
    public static function defaults(): array
    {
        return [
            ['incondicional','Hermanos de sangre','operations','Mayor número histórico de actividades semanales registradas, de cualquier tipo.',0,0,'★'],
            ['veterano','León, el profesional','hours','Mayor tiempo acumulado de grabaciones ODIN de operativos en los que sigue apuntado.',0,0,'◷'],
            ['inmortal','Solo puede quedar uno','no_unconscious_streak','Mayor racha de operativos participados sin inconsciencias.',0,0,'⬟'],
            ['resucitado','El renacido','recoveries','Mayor número de recuperaciones de inconsciencia.',0,0,'↻'],
            ['cristal','El rey de las siestas','unconscious_avg','Mayor promedio de inconsciencias por operativo.',3,0,'✚'],
            ['fracturas','El hombre de cristal','fractures','Mayor número histórico de fracturas nuevas registradas por ODIN, por parte del cuerpo.',0,0,'✚'],
            ['gravedad','Aterriza como puedas','fall','Mayor número de inconsciencias estimadas tras una caída de altura.',0,0,'↓'],
            ['explosiones','En tierra hostil','explosion','Mayor número de inconsciencias estimadas por explosiones.',0,0,'✹'],
            ['iman','El imán de balas','friendly_received','Mayor número de ráfagas recibidas de otros jugadores humanos.',0,0,'◎'],
            ['peligro','Con amigos así...','friendly_hits','Mayor número de ráfagas dirigidas contra otros jugadores humanos.',0,0,'⚠'],
            ['especialista-at','Traedme a Thanos','at_accuracy','Mayor precisión histórica AT estimada mediante telemetría y proximidad, sin confundir lanzamientos con impactos.',0,20,'⊕'],
            ['caminante','El caminante','walk_km','Mayor distancia recorrida a pie registrada.',0,0,'➜'],
            ['angel','El ángel de la guarda','rescues','Mayor número de compañeros reanimados.',0,0,'✚'],
            ['fantasma','El fantasma','smoke','Mayor número de granadas de humo utilizadas.',0,0,'☁'],
            ['arquitecto','Arquitecto del Edén','edited_missions','Mayor número de misiones distintas editadas.',0,0,'▣'],
            ['instructor','El sargento de hierro','courses_taught','Mayor número de actividades en las que ocupa un slot Instructor.',0,0,'▤'],
            ['aprendiz','El eterno padawan','students_slots','Mayor número de actividades en las que ocupa un slot Alumno.',0,0,'◆'],
            ['constante','El día de la marmota','best_streak','Récord de semanas consecutivas con pleno en dos operativos, admitiendo sustituciones.',0,0,'♨'],
            ['ultimo','Misión: Cancelada','urgent_withdrawals','Mayor número de operativos en los que fue desapuntado entre 2 horas antes y 24 horas después del inicio, incluso por administradores. Si vuelve a apuntarse, no cuenta.',0,0,'◴'],
            ['brazo-beisbolista','Brazo de beisbolista','frag','Mayor número histórico de granadas de fragmentación de mano lanzadas.',0,0,'⚾'],
            ['cazador-helicopteros','Black Hawk derribado','heli_destroyed','Mayor número estimado de aeronaves hostiles derribadas en vuelo con misiles o cohetes, tras observar su destrucción.',0,0,'⊕'],
        ];
    }
}
