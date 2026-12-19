/* Log a final state immediately: some killed entities are removed before the next 4s sample. */
params ["_victim"];
if (!isServer || {ODIN_sessionId isEqualTo ""} || {isNull _victim} || {isPlayer _victim}) exitWith {};
if !(_victim isKindOf "CAManBase" || {_victim isKindOf "LandVehicle"} || {_victim isKindOf "Air"} || {_victim isKindOf "Ship"}) exitWith {};
private _id = _victim call ODIN_fnc_contactId;
private _old = ODIN_globalRows getOrDefault [_id, []];
private _person = _victim isKindOf "CAManBase";
private _details = if (_person) then {[] } else {_victim call ODIN_fnc_vehicleDetails};
private _row = [_id,typeOf _victim,if (_person) then {"ai"} else {"emptyVehicle"},
    getPosASL _victim,false,(_old param [5,false]),_details param [1,""],
    _details param [2,""],_old param [8,"unknown"],round (getDir _victim),-1];
ODIN_globalRows set [_id,_row];
diag_log format ["ODIN GLOBAL %1 %2", ODIN_sessionId, [diag_tickTime-ODIN_startedAt,[_row]]];
