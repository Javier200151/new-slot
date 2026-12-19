from pathlib import Path
s = Path('app/Services/MissionControl/MissionControlDashboard.php').read_text(encoding='utf-8')
assert "'pboReady' => (bool) ($isCampaign ? ($pboReady || ! empty($campaign['pbo_existe'])) : $pboReady)," in s
assert "$campaignReady = $campaign && ! empty($campaign['pbo_existe']) && ! empty($campaign['progreso']);" in s
assert "($isCampaign ? (bool) $campaignReady : (bool) $pboReady)" in s
print('OK: estado PBO corregido; condiciones de lanzamiento sin alterar.')
