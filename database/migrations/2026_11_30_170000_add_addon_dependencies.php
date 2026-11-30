<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addons', function (Blueprint $table): void {
            $table->json('external_dependencies')->nullable();
        });
        Schema::create('addon_dependencies', function (Blueprint $table): void {
            $table->foreignId('addon_id')->constrained('addons')->cascadeOnDelete();
            $table->foreignId('dependency_id')->constrained('addons')->cascadeOnDelete();
            $table->primary(['addon_id', 'dependency_id']);
        });

        // Direct dependencies transcribed from the official wiki PDF, 2026-11-30.
        // Never create catalog entries or guess missing dependencies.
        $dependencies = [
            'A3TI REAP-IR' => ['CBA_A3'],
            'Academia' => ['SQA'],
            'ace' => ['CBA_A3'],
            'ace_complementos' => ['CBA_A3', 'ace', 'acre2'],
            'ace_complementos_vn' => ['CBA_A3', 'ace'],
            'ace_complementos_ww2' => ['CBA_A3', 'ace', 'ace_complementos', 'ACE_KAT'],
            'ACE_KAT' => ['CBA_A3', 'ace'],
            'acre2' => ['CBA_A3'],
            'AH-64D' => ['CBA_A3', 'ace', 'Hatchet Framework - Stable Version'],
            'ALIVE' => ['CBA_A3'],
            'AlphaGroupEquipment' => ['CBA_A3'],
            'Breaching_charge' => ['CBA_A3', 'ace'],
            'BRIDGE_Knocking' => ['CBA_A3', 'ace'],
            'coches' => ['CBA_A3', 'CUP_Vehicles', 'CUP_Units', 'CUP_Weapons'],
            'coches_fix' => ['CBA_A3', 'CUP_Units', 'CUP_Weapons', 'CUP_Vehicles'],
            'coches_sof' => ['CBA_A3', 'CUP_Vehicles', 'CUP_Units', 'CUP_Weapons', 'coches_fix'],
            'Colombian Armed Forces' => ['CBA_A3', 'RHSAFRF', 'RHSUSAF'],
            'cTab' => ['CBA_A3'],
            'CUP_Factions' => ['CBA_A3', 'CUP_Vehicles', 'CUP_Units', 'CUP_Weapons'],
            'CUP_Interiors' => ['CUP_Terrains_Core'],
            'CUP_Terrains_Maps' => ['CUP_Terrains_Core'],
            'CUP_Terrains_Maps2' => ['CUP_Terrains_Core'],
            'CUP_Units' => ['CBA_A3', 'CUP_Weapons'],
            'CUP_Vehicles' => ['CBA_A3', 'CUP_Units', 'CUP_Weapons'],
            'CUP_Weapons' => ['CBA_A3'],
            'EODS' => ['CBA_A3'],
            'EODS_Sanchez' => ['CBA_A3'],
            'estructuras_sof' => ['CBA_A3'],
            'FFAA' => ['CBA_A3'],
            'FOW' => ['CBA_A3'],
            'FPV Drone Crocus' => ['CBA_A3'],
            'halloween' => ['CBA_A3', 'ace'],
            'Hatchet H-60 pack - Stable Version' => ['Hatchet Framework - Stable Version', 'CBA_A3', 'ace'],
            'Hatchet Framework - Stable Version' => ['CBA_A3', 'ace'],
            'IFA3_ACE_Compat' => ['CBA_A3', 'ace', 'IFA3_AIO'],
            'IFA3_ACRE_Compat' => ['CBA_A3', 'ace', 'acre2', 'IFA3_AIO'],
            'IFA3_AIO' => ['CUP_Terrains_Core'],
            'JBAD_fix' => ['JBAD'],
            'LAFS - Light AI Fire Support' => ['FPV Drone Crocus'],
            'LAMBS' => ['CBA_A3'],
            'Leopard_2A6' => ['CBA_A3', 'ace'],
            'LYTHIUM_casas' => ['JBAD'],
            'MAP_Albasrah' => ['JBAD'],
            'MAP_AliabadRegion' => ['CUP_Terrains_Core', 'CUP_Terrains_Maps'],
            'MAP_Anizay' => ['CUP_Terrains_Core'],
            'MAP_Bastogne1944' => ['CUP_Terrains_Core', 'SPEX - Spearhead Extended', 'IFA3_AIO', 'ace', 'CBA_A3'],
            'MAP_Chernarus2035' => ['CUP_Terrains_Core'],
            'MAP_Clafghan' => ['CUP_Terrains_Core'],
            'MAP_FATA' => ['CUP_Terrains_Core', 'CUP_Terrains_Maps'],
            'MAP_Hazar-KotValley' => ['CUP_Terrains_Core', 'CUP_Terrains_Maps'],
            'MAP_Kujari' => ['CUP_Terrains_Core'],
            'MAP_KunduzRiver' => ['CUP_Terrains_Core', 'CUP_Terrains_Maps'],
            'MAP_LYTHIUM' => ['JBAD'],
            'MAP_Majan' => ['CUP_Terrains_Core', 'LYTHIUM_casas'],
            'MAP_Mandol' => ['JBAD'],
            'MAP_North Takistan' => ['CUP_Terrains_Core'],
            'MAP_Ruha' => ['CUP_Terrains_Core'],
            'MAP_Sahatra' => ['CUP_Terrains_Core'],
            'MAP_Sumava' => ['CUP_Terrains_Core'],
            'MAP_Uzbin' => ['CUP_Terrains_Core'],
            'MAP_Virolahti' => ['CUP_Terrains_Core'],
            'MH-47G' => ['ace', 'Hatchet Framework - Stable Version'],
            'Northern_Fronts_Terrains' => ['CUP_Terrains_Core', 'IFA3_AIO'],
            'PLA' => ['CUP_Units', 'CUP_Weapons', 'CUP_Vehicles'],
            'RHSGREF' => ['RHSAFRF', 'RHSUSAF'],
            'RHSSAF' => ['RHSAFRF', 'RHSUSAF'],
            'RUG_DSAI' => ['CBA_A3'],
            'S_S' => ['CBA_A3'],
            'S_S-Marpat' => ['CBA_A3', 'S_S', 'S_S-NewWave'],
            'S_S-NewWave' => ['CBA_A3', 'S_S'],
            'SimplexSS' => ['CBA_A3', 'ace'],
            'Simplex' => ['CBA_A3', 'ace'],
            'Speshal_Breach' => ['CBA_A3', 'ace', 'Speshal_Core'],
            'Speshal_Melee' => ['CBA_A3', 'Speshal_Core'],
            'SQA_factions_AFGN' => ['CBA_A3', 'ALIVE', 'CUP_Factions', 'CUP_Units', 'CUP_Vehicles', 'CUP_Weapons', 'RHSAFRF', 'RHSGREF', 'RHSUSAF'],
            'SQA_factions_cartel_mencey' => ['CBA_A3', 'ace', 'ACE_KAT', 'CUP_Factions', 'CUP_Units', 'CUP_Vehicles', 'CUP_Weapons'],
            'SQA_factions_koreans' => ['CUP_Units', 'CUP_Vehicles', 'CUP_Weapons'],
            'SQA_factions_RF' => ['CBA_A3', 'ALIVE', 'CUP_Factions', 'CUP_Units', 'CUP_Vehicles', 'CUP_Weapons', 'RHSAFRF', 'RHSUSAF'],
            'SQA_UAV' => ['CBA_A3', 'ace', 'CUP_Units', 'CUP_Vehicles', 'CUP_Weapons', 'RHSUSAF'],
            'tklama_m119a3' => ['CBA_A3', 'ace', 'tklama_mortars'],
            'tklama_mortars' => ['CBA_A3', 'ace'],
            'ucm_utilities_construction_mod' => ['CBA_A3'],
            'Zeus Enhanced' => ['CBA_A3'],
        ];
        $external = [
            'acre2' => ['TeamSpeak 3'],
            'MAP_Bastogne1944' => ['SPE'],
            'MAP_HurtgenForest' => ['SPE'],
            'MAP_PegasusBridge' => ['SPE'],
            'MAP_Prokhorovka1943' => ['SPE'],
            'SPEX - Spearhead Extended' => ['SPE'],
            'SQA_factions_cartel_mencey' => ['VN'],
            'vn_extra' => ['SOG'],
        ];
        $normalize = fn (string $name): string => mb_strtolower(ltrim(trim($name), '@'));
        $catalog = DB::table('addons')->get(['id', 'name'])->groupBy(fn ($addon) => $normalize($addon->name));
        $lookup = function (string $name) use ($catalog, $normalize): ?int {
            $matches = $catalog->get($normalize($name));
            return $matches?->count() === 1 ? (int) $matches->first()->id : null;
        };
        foreach ($dependencies as $name => $required) {
            $id = $lookup($name);
            if ($id === null) { continue; }
            foreach ($required as $dependency) {
                $target = $lookup($dependency);
                if ($target === null) {
                    // Preserve unresolved wiki names for manual reconciliation.
                    $external[$name][] = $dependency;
                } elseif ($target !== $id) {
                    DB::table('addon_dependencies')->insertOrIgnore(['addon_id' => $id, 'dependency_id' => $target]);
                }
            }
        }
        foreach ($external as $name => $required) {
            $id = $lookup($name);
            if ($id !== null) {
                DB::table('addons')->where('id', $id)->update([
                    'external_dependencies' => json_encode(array_values(array_unique($required)), JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_dependencies');
        Schema::table('addons', fn (Blueprint $table) => $table->dropColumn('external_dependencies'));
    }
};
