params [["_sender", -1, [0]], ["_key", [], [[]]], ["_session", "", [""]], ["_reports", [], [[]]]];
if (!isServer || {_sender <= 2} || {_session == ""} || {_session != ODIN_sessionId}
    || {count _reports > 24}) exitWith {};
private _peer = ODIN_combatPeers getOrDefault [_sender, []];
if (_peer isEqualTo [] || {!(_key isEqualTo (_peer select 0))}) exitWith {};
private _players = allPlayers;
private _index = _players findIf {owner _x == _sender && {isPlayer _x} && {!(_x isKindOf "HeadlessClient_F")}};
if (_index < 0) exitWith {};
private _observer = _players select _index;
private _viewer = _observer call ODIN_fnc_playerId;
if (_viewer == 0) exitWith {};
private _playerId = getPlayerID _observer;

private _point = {
    _this isEqualTypeArray [0, 0] && {_this findIf {!finite _x} < 0}
};
{
    if (!isNil "_x" && {_x isEqualTypeArray ["", [], []]}) then {
        _x params ["_name", "_style", "_path"];
        if (_name != "" && {count _name <= 180} && {count _path <= 2048} && {count _path mod 2 == 0}
            && {_path findIf {isNil "_x" || {!(_x isEqualType 0)} || {!finite _x}} < 0}
            && {_style isEqualTo [] || {
                count _style == 10 && {
                    _style params [["_channel", -100, [0]], ["_shape", "", [""]], "_pos", "_size",
                        ["_dir", -1, [0]], "_color", ["_alpha", -1, [0]], "_title", "_icon", "_brush"];
                    _channel >= -1 && {_channel <= 65} && {_channel == floor _channel}
                    && {_shape in ["ICON", "RECTANGLE", "ELLIPSE", "POLYLINE"]}
                    && {if (_shape == "POLYLINE") then {count _path >= 4} else {_path isEqualTo []}}
                    && {_pos call _point} && {_size call _point}
                    && {finite _dir} && {_alpha >= 0} && {_alpha <= 1}
                    && {(_color isEqualType "" && {count _color <= 80}) || {
                        _color isEqualTypeArray [0, 0, 0, 0] && {_color findIf {!finite _x} < 0}
                    }}
                    && {_title isEqualType "" && {count _title <= 96}}
                    && {_icon isEqualType "" && {count _icon <= 60}}
                    && {_brush isEqualType "" && {count _brush <= 36}}
                }
            }}) then {
            if ((_name select [0, 15]) == "_USER_DEFINED #") then {
                if !(ODIN_markerNativeDeletes getOrDefault [_name, false]) then {
                    private _observations = ODIN_markerObservations getOrDefault [_name, []];
                    private _i = _observations findIf {(_x select 0) == _sender};
                    if (_style isEqualTo []) then {
                        if (_i >= 0) then {_observations deleteAt _i};
                    } else {
                        if (_i < 0) then {_i = count _observations};
                        _observations set [_i, [_sender, _playerId, _viewer, [_style, _path]]];
                    };
                    if (_observations isEqualTo []) then {
                        ODIN_markerObservations deleteAt _name;
                    } else {
                        ODIN_markerObservations set [_name, _observations];
                    };
                    [_name] call ODIN_fnc_recordMarker;
                };
            } else {
                private _key = [_sender, _name];
                private _names = ODIN_localMarkerNames getOrDefault [_sender, [], true];
                if (_style isEqualTo [] || {markerShape _name != ""}) then {
                    [_key] call ODIN_fnc_emitMarker;
                    private _index = _names find _name;
                    if (_index >= 0) then {_names deleteAt _index};
                } else {
                    _names pushBackUnique _name;
                    _style = +_style;
                    _style set [0, 66]; // A client-only script marker has exactly one viewer.
                    [_key, 0, _style, [_viewer], _path] call ODIN_fnc_emitMarker;
                };
            };
        };
    };
} forEach _reports;
