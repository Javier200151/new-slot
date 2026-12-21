<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;

        // Only migrate criteria that still use the original metric; admins' names,
        // images, symbols, visibility, filters, ordering and other customizations survive.
        foreach ([
            ['inmortal','no_unconscious_pct','no_unconscious_streak', ['min_events'=>0]],
            ['aprendiz','courses_attended','students_slots', []],
            ['ultimo','late_withdrawals','urgent_withdrawals', []],
        ] as [$slug,$old,$new,$values]) {
            DB::table('statistic_badges')->where('slug',$slug)->where('metric',$old)
                ->update(['metric'=>$new]+$values);
        }
        DB::table('statistic_badges')->where('slug','cristal')->where('metric','unconscious_avg')
            ->update(['min_events'=>3]);
        foreach ([
            'incondicional'=>['Mayor número de operativos oficiales registrados.', 'Mayor número histórico de actividades semanales registradas, de cualquier tipo.'],
            'veterano'=>['Mayor tiempo registrado en operativos.', 'Mayor tiempo sumado por las grabaciones ODIN de operativos en los que sigue apuntado.'],
            'inmortal'=>['Mayor porcentaje de operativos registrados sin inconsciencias.', 'Récord de operativos participados sin caer inconsciente.'],
            'constante'=>['Récord de operativos oficiales consecutivos de martes y viernes.', 'Récord de semanas consecutivas con pleno de operativos, admitiendo sustituciones.'],
            'peligro'=>['Mayor número de impactos aliados provocados.', 'Mayor número de episodios de fuego contra otros jugadores humanos.'],
            'iman'=>['Mayor número de impactos aliados recibidos.', 'Mayor número de episodios de fuego recibidos de otros jugadores humanos.'],
            'aprendiz'=>['Mayor número de cursos con inscripción registrada.', 'Mayor número de actividades apuntado a un slot de tipo Alumno.'],
            'instructor'=>['Miembro que más cursos ha impartido como instructor.', 'Mayor número de actividades apuntado a un slot de tipo Instructor.'],
            'ultimo'=>['Mayor número de desapuntes voluntarios el día del operativo.', 'Mayor número de desapuntes en las dos horas anteriores o después del operativo, incluso realizados por administradores.'],
        ] as $slug=>[$old,$new]) {
            DB::table('statistic_badges')->where('slug',$slug)->where('description',$old)->update(['description'=>$new]);
        }

        DB::table('statistic_badges')->where('slug','queda-algun-hueco')
            ->where('description','Más operativos en los que se apuntó por sí mismo entre 30 minutos antes y 30 minutos después de la hora de inicio. Un máximo de una inscripción por jugador y operativo.')
            ->update(['description'=>'Mayor número de operativos en los que se apuntó por sí mismo desde 30 minutos antes del inicio, también después de finalizar. Máximo un punto por operativo.']);
        DB::table('statistic_badges')->where('slug','cristal')
            ->where('description','Mayor promedio de inconsciencias por operativo.')
            ->update(['description'=>'Mayor promedio de inconsciencias por operativo, mínimo 3 operativos registrados con ODIN.']);
        DB::table('statistic_badges')->where('slug','explosiones')
            ->whereIn('description',['Mayor número de inconsciencias por explosiones.','Mayor número de inconsciencias estimadas por explosiones.'])
            ->update(['description'=>'Mayor número de inconsciencias asociadas a explosiones, estimadas en un radio de 10 m y 3 s.']);
        DB::table('statistic_badges')->where('slug','aprendiz')
            ->where('description','Mayor número de cursos terminados como alumno.')
            ->update(['description'=>'Mayor número de actividades apuntado a un slot de tipo Alumno.']);
        DB::table('statistic_badges')->insertOrIgnore([
            'slug'=>'brazo-beisbolista','name'=>'Brazo de beisbolista',
            'metric'=>'frag','description'=>'Mayor número histórico de granadas de fragmentación de mano lanzadas.',
            'symbol'=>'⚾','direction'=>'desc','min_events'=>0,'min_samples'=>0,
            'is_active'=>true,'show_public'=>true,
            'display_order'=>((int)DB::table('statistic_badges')->max('display_order'))+1,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function down(): void
    {
        // Non-destructive rollback: do not undo admins' badges or delete earned metrics.
    }
};
