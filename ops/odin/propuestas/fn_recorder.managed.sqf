// PROPUESTA PARA EL AUTOR DE ODIN. NO ES UN ARCHIVO ACTIVO NI UN PBO COMPILADO.
// Variante para el dedicado gestionado por Squad ALPHA; no usar en instalaciones autonomas.
// Sustituye el postInit de fn_recorder SOLO tras validacion del autor y prueba en Arma.
if (!isMultiplayer || {!isServer}) exitWith {};
ODIN_missionEnded = false;
addMissionEventHandler ["MPEnded", {
    ODIN_missionEnded = true;
    if (!isNil "ODIN_fnc_finishRecording") then {
        ["mission-ended"] call ODIN_fnc_finishRecording;
    };
}];
if (!isDedicated) exitWith { [""] call ODIN_fnc_startRecording };
[] spawn {
    private _done = false;
    while {!_done && {!ODIN_missionEnded} && {isNil "ODIN_fnc_finishRecording"}} do {
        if (!(missionNamespace getVariable ["SQA_ODIN_RECOVERY_PENDING", false])) then {
            missionNamespace setVariable ["SQA_ODIN_RECOVERY_PENDING", true];
            // Every invocation creates a new native instance_id. A transient 409 is never replayed.
            private _decision = [] call ODIN_fnc_launchPolicy;
            _decision params [["_enabled", false, [true]], ["_launchId", "", [""]]];
            if (count _launchId == 36) then {
                // Explicit skip is terminal, not a transient failure. Never start without a valid ID.
                _done = true;
                if (_enabled && {!ODIN_missionEnded} && {isNil "ODIN_fnc_finishRecording"}) then {
                    [_launchId] call ODIN_fnc_startRecording;
                };
            } else {
                diag_log "[ODIN] Managed policy not confirmed; retry in 15 seconds.";
            };
            missionNamespace setVariable ["SQA_ODIN_RECOVERY_PENDING", false];
        };
        if (!_done && {!ODIN_missionEnded} && {isNil "ODIN_fnc_finishRecording"}) then {sleep 15;};
    };
};
