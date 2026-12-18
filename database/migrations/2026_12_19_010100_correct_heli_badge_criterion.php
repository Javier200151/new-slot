<?php

use App\Services\Statistics\MetricCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // For installations that already ran the initial, superseded 032e.
        $badge=DB::table('statistic_badges')->where('slug','cazador-helicopteros')
            ->where('metric','heli_aa_accuracy')->first();
        if(!$badge)return;
        $update=['metric'=>'heli_destroyed','holder_id'=>null,'holder_value'=>null,'updated_at'=>now()];
        if((int)$badge->min_samples===3)$update['min_samples']=0;
        if($badge->description==='Mayor precisión histórica estimada con misiles antiaéreos contra helicópteros hostiles en el simulador.'){
            foreach(MetricCatalog::defaults() as $definition)
                if($definition[0]==='cazador-helicopteros')$update['description']=$definition[3];
        }
        DB::table('statistic_badges')->where('id',$badge->id)->where('metric','heli_aa_accuracy')->update($update);
    }

    public function down(): void
    {
        // Do not restore an incorrect criterion or discard user settings.
    }
};
