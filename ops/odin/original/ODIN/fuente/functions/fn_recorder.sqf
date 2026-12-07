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
    ([] call ODIN_fnc_launchPolicy) params ["_enabled", "_launchId"];
    if (_enabled && {!ODIN_missionEnded}) then {
        [_launchId] call ODIN_fnc_startRecording;
    };
};