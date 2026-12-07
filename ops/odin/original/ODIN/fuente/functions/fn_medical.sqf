params ["_unit"];
private _fractures = _unit getVariable ["ace_medical_fractures", []];
private _katFractures = _unit getVariable ["kat_surgery_fractures", []];
private _splints = _unit getVariable ["ace_medical_splints", []];
private _parts = [];
for "_index" from 0 to 5 do {
    private _ace = _fractures param [_index, 0, [0]];
    private _kat = _katFractures param [_index, 0, [0]];
    private _splinted = (_splints param [_index, 0]) in [true, 1] || {_ace < 0};
    _parts pushBack (if (_kat >= 2) then {2} else {
        if (_kat > 0 || {_ace > 0}) then {1} else {[0, 3] select _splinted}
    });
};
private _airway = toLower (_unit getVariable ["kat_airway_airway_item", ""]);
private _gas = _unit getVariable ["kat_circulation_bloodGas", []];
private _vitals = [
    100 * (_gas param [2, -0.01, [0]]),
    _unit getVariable ["kat_hypothermia_unitTemperature", -1],
    _unit getVariable ["ace_medical_bloodVolume", -1],
    _unit getVariable ["ace_medical_bloodPressure", []],
    _gas
];
[
    _parts, _airway select [0, 32],
    _unit getVariable ["kat_breathing_pneumothorax", 0],
    _unit getVariable ["kat_breathing_deepPenetratingInjury", false],
    _unit getVariable ["kat_breathing_tensionpneumothorax", false],
    _unit getVariable ["kat_breathing_hemopneumothorax", false],
    _unit getVariable ["kat_breathing_activeChestSeal", false],
    _unit getVariable ["kat_airway_occluded", false],
    _unit getVariable ["kat_airway_obstruction", false],
    _unit getVariable ["kat_airway_recovery", false],
    _unit getVariable ["kat_breathing_nasalCannula", false],
    _unit getVariable ["ace_medical_inCardiacArrest", false],
    _unit getVariable ["ace_medical_tourniquets", []],
    _unit getVariable ["kat_pharma_IV", _unit getVariable ["kat_surgery_IV", []]],
    _unit getVariable ["kat_circulation_DefibrillatorPads_Connected", false],
    _vitals,
    _unit getVariable ["kat_breathing_oxygenMaskActive", false]
]
