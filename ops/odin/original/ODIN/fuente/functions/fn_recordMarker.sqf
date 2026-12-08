params ["_marker", ["_creator", objNull], ["_createdChannel", -2]];

private _identity = ODIN_mapMarkers getOrDefault [_marker, []];
private _channelHint = _identity param [4, -2];
if (_createdChannel != -2) then {_channelHint = _createdChannel};
if (isNull _creator && {(_marker select [0, 15]) == "_USER_DEFINED #"} && {(_identity param [0, ""]) == ""}) then {
    private _ownerId = ((_marker select [15]) splitString "/") param [0, ""];
    private _index = allPlayers findIf {getPlayerID _x == _ownerId};
    if (_index >= 0) then {_creator = allPlayers select _index};
};
if (!isNull _creator) then {
    _identity = [getPlayerUID _creator, side (group _creator), group _creator, vehicle _creator, _channelHint];
} else {
    if (_identity isEqualTo []) then {_identity = ["", sideUnknown, grpNull, objNull, _channelHint]};
    _identity set [4, _channelHint];
};
ODIN_mapMarkers set [_marker, _identity];
if (ODIN_sessionId == "") exitWith {};

private _reports = ODIN_markerObservations getOrDefault [_marker, []];
private _data = [_marker, _channelHint] call ODIN_fnc_markerData;
if (_data isEqualTo [] && {markerShape _marker == ""} && {_reports isNotEqualTo []}) then {
    // The creator is preferred when the dedicated server has no copy of the marker.
    private _ownerId = ((_marker select [15]) splitString "/") param [0, ""];
    private _index = _reports findIf {(_x select 1) == _ownerId};
    _data = (_reports select (_index max 0)) select 3;
};
if (_data isEqualTo []) exitWith {
    [_marker] call ODIN_fnc_emitMarker;
    if (markerShape _marker == "") then {ODIN_mapMarkers deleteAt _marker};
};
_identity params ["_uid", "_side", "_group", "_vehicle"];
_data params ["_style", "_path"];
private _channel = _style select 0;
private _author = if (_uid != "") then {ODIN_playerIds getOrDefault [_uid, count ODIN_playerIds + 1, true]} else {0};
private _viewers = [];
if !(_channel in [-1, 0, 16]) then {
    if (_author > 0) then {_viewers pushBack _author};
    private _members = switch (_channel) do {
        case 1: {if (_side == sideUnknown) then {[]} else {allPlayers select {side (group _x) == _side}}};
        case 2: {if (_side == sideUnknown) then {[]} else {allPlayers select {side (group _x) == _side && {leader (group _x) == _x}}}};
        case 3: {if (isNull _group) then {[]} else {units _group}};
        case 4: {if (isNull _vehicle || {_vehicle isKindOf "CAManBase"}) then {[]} else {crew _vehicle}};
        case 5: {[]};
        default {
            private _radioId = if (_channel >= 6 && {_channel <= 15}) then {_channel - 5} else {
                if (_channel >= 26 && {_channel <= 65}) then {_channel - 15} else {0}
            };
            if (_radioId == 0) then {[]} else {
                private _radio = radioChannelInfo _radioId;
                if (_radio param [5, false]) then {_radio param [3, []]} else {[]}
            }
        };
    };
    {
        private _viewer = _x call ODIN_fnc_playerId;
        if (_viewer > 0) then {_viewers pushBackUnique _viewer};
    } forEach _members;
    if (_channel == 5 || {_uid == ""}) then {
        {_viewers pushBackUnique (_x select 2)} forEach _reports;
    };
};
[_marker, _author, _style, _viewers, _path] call ODIN_fnc_emitMarker;
