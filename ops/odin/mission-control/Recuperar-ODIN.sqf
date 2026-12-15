// Ejecutar UNA VEZ en la consola de depuracion de Arma 3: SERVER EXEC.
// Solo inicializa el addon instalado si Laravel concede una politica record con UUID.
// No usa remoteExec ni modifica las politicas de la web. Diagnostico solo en RPT.
if (!isServer || {!isDedicated}) exitWith {};
if (isNil "ODIN_missionEnded" || {isNil "ODIN_fnc_launchPolicy"} || {isNil "ODIN_fnc_startRecording"}) exitWith {
    diag_log "[ODIN RECOVERY] Addon not initialized or missing. No action.";
};
if (ODIN_missionEnded) exitWith {diag_log "[ODIN RECOVERY] Mission already ended.";};
if (!isNil "ODIN_fnc_finishRecording" || {missionNamespace getVariable ["SQA_ODIN_RECOVERY_PENDING", false]}) exitWith {
    diag_log "[ODIN RECOVERY] Recorder already initialized or request in progress. No duplicate recorder.";
};
missionNamespace setVariable ["SQA_ODIN_RECOVERY_PENDING", true];
[] spawn {
    private _decision = [] call ODIN_fnc_launchPolicy;
    _decision params [["_enabled", false, [true]], ["_launchId", "", [""]]];
    if (_enabled && {count _launchId == 36} && {!ODIN_missionEnded} && {isNil "ODIN_fnc_finishRecording"}) then {
        diag_log format ["[ODIN RECOVERY] Authorized start: %1", _launchId];
        [_launchId] call ODIN_fnc_startRecording;
    } else {
        diag_log "[ODIN RECOVERY] Recording not started. Check web policy, current mission and recorder state.";
    };
    missionNamespace setVariable ["SQA_ODIN_RECOVERY_PENDING", false];
};
