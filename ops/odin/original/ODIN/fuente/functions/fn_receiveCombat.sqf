if (!isServer || {!(_this isEqualType [])}) exitWith {};
params [["_sender", -1, [0]], ["_key", [], [[]]], ["_reports", [], [[]]]];
if (_sender <= 2 || {count _key != 3} || {count _reports > 24}) exitWith {};
private _state = ODIN_combatPeers getOrDefault [_sender, []];
if (_state isEqualTo [] || {!(_key isEqualTo (_state select 0))}) exitWith {};

if !(_state select 1) then {
    _state set [1, true];
    diag_log format ["[ODIN] Remote combat capture ready. owner=%1", _sender];
};
{
    if (!isNil "_x" && {_x isEqualType []}) then {[_x, _sender] call ODIN_fnc_reportCombat};
} forEach _reports;
