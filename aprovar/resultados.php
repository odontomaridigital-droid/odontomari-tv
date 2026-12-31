<?php
/* Dashboard de resultados dos posts nas redes.
   O Muse envia os números uma vez por dia (servidor/api-social/metricas.php); esta página só mostra.
   ?exemplo=1 mostra o modelo com números inventados (para ver como fica antes de haver dados reais). */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';
require __DIR__ . '/_social.php';
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$n0 = function ($v) { return $v === null ? '—' : number_format((float)$v, 0, ',', '.'); };
$pct = function ($v) { return number_format($v * 100, 1, ',', '.') . '%'; };
$exemplo = isset($_GET['exemplo']);
$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = new DateTime('now', $tz);
$COR = ['instagram' => '#c13584', 'facebook' => '#1877f2', 'tiktok' => '#0f9d9a'];

$posts = []; $perfis = []; $com = ['pend' => 0, 'apr' => 0, 'env' => 0, 'rec' => 0]; $ultimo = null;
if ($exemplo) {
  mt_srand(7);
  $temas = ['fio-dental', 'escovacao-correta', 'dente-de-leite', 'saliva', 'esmalte', 'troca-da-escova', 'gengiva', 'sensibilidade'];
  $base = [1.0, 1.7, 1.3, 0.8, 1.1, 0.9, 1.5, 1.2];
  for ($i = 13; $i >= 0; $i--) {
    $d = (clone $hoje)->modify("-$i days");
    $perfis['instagram'][$d->format('Y-m-d')] = ['seguidores' => 1180 + (13 - $i) * 9 + mt_rand(0, 6), 'alcance_7d' => 4200 + (13 - $i) * 160];
    $perfis['tiktok'][$d->format('Y-m-d')] = ['seguidores' => 64 + (13 - $i) * 3 + mt_rand(0, 2), 'visualizacoes_7d' => 900 + (13 - $i) * 90];
  }
  for ($i = 11; $i >= 1; $i--) {
    $d = (clone $hoje)->modify("-$i days"); $k = ($i + 3) % 8;
    foreach (['instagram' => 1.0, 'tiktok' => 0.55] as $pl => $f) {
      $vis = (int)(620 * $base[$k] * $f * (0.8 + mt_rand(0, 40) / 100) * (1 + (12 - $i) / 40));
      $nome = $d->format('Y-m-d') . '-' . $temas[$k];
      $posts[$pl . '|' . $nome] = ['nome' => $nome, 'plataforma' => $pl, 'publicado_em' => $d->format('Y-m-d') . 'T18:30:00-03:00', 'url' => '',
        'visualizacoes' => $vis, 'curtidas' => (int)($vis * 0.07), 'comentarios' => (int)($vis * 0.006), 'compartilhamentos' => (int)($vis * 0.01),
        'salvamentos' => $pl === 'instagram' ? (int)($vis * 0.015) : null, 'alcance' => $pl === 'instagram' ? (int)($vis * 0.8) : null,
        'novos_seguidores' => $pl === 'instagram' ? (int)($vis / 160) : null, 'tempo_medio_assistido_s' => $pl === 'instagram' ? round(5 + mt_rand(0, 40) / 10, 1) : null];
    }
  }
  $com = ['pend' => 3, 'apr' => 2, 'env' => 14, 'rec' => 22]; $ultimo = $hoje->format('Y-m-d');
} elseif ($protegida) {
  $arqs = glob(soc_raiz() . '/metricas/*.json') ?: []; sort($arqs);
  foreach ($arqs as $f) {
    $dia = basename($f, '.json'); $j = json_decode((string)file_get_contents($f), true);
    if (!is_array($j)) continue;
    foreach ($j['perfil'] ?? [] as $pl => $d) $perfis[$pl][$dia] = $d;
    foreach ($j['posts'] ?? [] as $p) $posts[$p['plataforma'] . '|' . $p['nome']] = $p;
  }
  $ultimo = $arqs ? basename(end($arqs), '.json') : null;
  $c = function ($d) { return count(glob(soc_raiz() . "/comentarios/$d/*.json") ?: []); };
  $com = ['pend' => $c('pendentes'), 'apr' => $c('aprovados'), 'env' => $c('enviados'), 'rec' => $c('pendentes') + $c('aprovados') + $c('enviados') + $c('recusados')];
}
$tema = function ($nome) { return preg_replace(['/^\d{4}-\d{2}-\d{2}-/', '/-fixo$/'], '', $nome); };
$ACENTOS = ['escovacao' => 'escovação', 'saude' => 'saúde', 'vespera' => 'véspera', 'higienizacao' => 'higienização', 'prevencao' => 'prevenção', 'alimentacao' => 'alimentação', 'proteses' => 'próteses', 'protese' => 'prótese', 'ortodontia' => 'ortodontia', 'bebes' => 'bebês', 'bebe' => 'bebê', 'cancer' => 'câncer', 'mito' => 'mito', 'voce' => 'você', 'sabia' => 'sabia', 'curiosidade' => 'curiosidade', 'tecnologia' => 'tecnologia', 'clareamento' => 'clareamento', 'ultimo' => 'último', 'ano' => 'ano', 'dor' => 'dor', 'agua' => 'água', 'acucar' => 'açúcar', 'gestacao' => 'gestação', 'gravidez' => 'gravidez', 'criancas' => 'crianças', 'crianca' => 'criança'];
$bonito = function ($t) use ($ACENTOS) { $w = explode('-', $t); foreach ($w as &$x) if (isset($ACENTOS[$x])) $x = $ACENTOS[$x]; return ucfirst(implode(' ', $w)); };
$tem = $posts || $perfis;

/* ---------- cálculos ---------- */
$limite7 = (clone $hoje)->modify('-6 days')->format('Y-m-d');
$s7 = ['posts' => 0, 'vis' => 0, 'eng' => 0];
$temas = []; $plat = ['instagram' => ['n' => 0, 'vis' => 0], 'facebook' => ['n' => 0, 'vis' => 0], 'tiktok' => ['n' => 0, 'vis' => 0]];
foreach ($posts as $p) {
  $vis = (int)$p['visualizacoes']; $eng = (int)$p['curtidas'] + (int)$p['comentarios'] + (int)$p['compartilhamentos'] + (int)$p['salvamentos'];
  if (substr($p['nome'], 0, 10) >= $limite7) { $s7['posts']++; $s7['vis'] += $vis; $s7['eng'] += $eng; }
  $t = $tema($p['nome']);
  if (!isset($temas[$t])) $temas[$t] = ['tema' => $t, 'n' => 0, 'vis' => 0];
  $temas[$t]['n']++; $temas[$t]['vis'] += $vis;
  if (isset($plat[$p['plataforma']])) { $plat[$p['plataforma']]['n']++; $plat[$p['plataforma']]['vis'] += $vis; }
}
foreach ($temas as &$t) $t['media'] = $t['vis'] / max(1, $t['n']); unset($t);
uasort($temas, function ($a, $b) { return $b['media'] <=> $a['media']; });
$temas = array_values($temas);
$seg = function ($pl) use ($perfis, $limite7) {   // seguidores hoje e variação nos últimos 7 dias
  $s = $perfis[$pl] ?? []; if (!$s) return [null, null]; ksort($s);
  $dias = array_keys($s); $ult = $s[end($dias)]['seguidores'] ?? null; $ref = null;
  foreach ($s as $d => $v) { if ($d >= $limite7 && isset($v['seguidores'])) { $ref = $v['seguidores']; break; } }
  return [$ult, ($ult !== null && $ref !== null) ? $ult - $ref : null];
};
list($segIg, $dIg) = $seg('instagram'); list($segTk, $dTk) = $seg('tiktok'); list($segFb, $dFb) = $seg('facebook');
$segTotal = ($segIg ?? 0) + ($segTk ?? 0) + ($segFb ?? 0); $dTotal = ($dIg ?? 0) + ($dTk ?? 0) + ($dFb ?? 0);

/* resumo em frases simples */
$resumo = [];
if ($s7['posts']) {
  $resumo[] = 'Nos últimos 7 dias foram <b>' . $s7['posts'] . ' publicações</b> e <b>' . $n0($s7['vis']) . ' visualizações</b>.';
  if ($dTotal) $resumo[] = 'Os perfis ' . ($dTotal > 0 ? 'ganharam <b>' . $n0($dTotal) . ' seguidores</b>' : 'perderam <b>' . $n0(-$dTotal) . ' seguidores</b>') . ' no período.';
}
if (count($temas) >= 2) $resumo[] = 'Tema que mais rende até agora: <b>' . $e($bonito($temas[0]['tema'])) . '</b>. O que menos rende: <b>' . $e($bonito(end($temas)['tema'])) . '</b>.';

/* ---------- gráficos (SVG simples, sem biblioteca) ---------- */
function g_linha($serie, $cor, $campo) {
  ksort($serie); $v = []; $d = [];
  foreach ($serie as $dia => $x) if (isset($x[$campo])) { $v[] = $x[$campo]; $d[] = $dia; }
  if (count($v) < 2) return '<p class="nota">O gráfico aparece quando houver pelo menos 2 dias de números.</p>';
  $W = 320; $H = 120; $pl = 8; $pb = 20; $mn = min($v); $mx = max($v); if ($mx == $mn) { $mx++; $mn--; }
  $pts = []; foreach ($v as $i => $y) $pts[] = round($pl + $i * ($W - 2 * $pl) / (count($v) - 1), 1) . ',' . round($H - $pb - ($y - $mn) / ($mx - $mn) * ($H - $pb - 12), 1);
  $ult = explode(',', end($pts));
  return '<svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Seguidores por dia"><polyline fill="none" stroke="' . $cor . '" stroke-width="2.5" stroke-linejoin="round" points="' . implode(' ', $pts) . '"/>'
    . '<circle cx="' . $ult[0] . '" cy="' . $ult[1] . '" r="4" fill="' . $cor . '"/>'
    . '<text x="' . $pl . '" y="' . ($H - 4) . '" font-size="10" fill="#6b6b70">' . date('d/m', strtotime($d[0])) . '</text>'
    . '<text x="' . ($W - $pl) . '" y="' . ($H - 4) . '" font-size="10" fill="#6b6b70" text-anchor="end">' . date('d/m', strtotime(end($d))) . '</text>'
    . '<text x="' . $pl . '" y="12" font-size="10" fill="#6b6b70">' . number_format($mx, 0, ',', '.') . '</text></svg>';
}
function g_barras($posts, $COR) {
  uasort($posts, function ($a, $b) { return strcmp($a['nome'] . $a['plataforma'], $b['nome'] . $b['plataforma']); });
  $l = array_slice(array_values($posts), -21); if (!$l) return '';
  $W = 320; $H = 150; $pb = 22; $mx = 1; foreach ($l as $p) $mx = max($mx, (int)$p['visualizacoes']);
  $bw = ($W - 10) / count($l); $s = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Visualizações por post">';
  foreach ($l as $i => $p) {
    $h = (int)$p['visualizacoes'] / $mx * ($H - $pb - 14); $x = 5 + $i * $bw;
    $s .= '<rect x="' . round($x + 1, 1) . '" y="' . round($H - $pb - $h, 1) . '" width="' . round($bw - 2.5, 1) . '" height="' . round($h, 1) . '" rx="2" fill="' . ($COR[$p['plataforma']] ?? '#999') . '"/>';
    if ($i % 2 == 0) $s .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($H - 6) . '" font-size="9" fill="#6b6b70" text-anchor="middle">' . date('d/m', strtotime(substr($p['nome'], 0, 10))) . '</text>';
  }
  return $s . '<text x="5" y="11" font-size="10" fill="#6b6b70">máx. ' . number_format($mx, 0, ',', '.') . '</text></svg>';
}
function g_hbar($itens, $cor) {  // [[rótulo, valor, texto]]
  if (!$itens) return ''; $mx = 1; foreach ($itens as $i) $mx = max($mx, $i[1]); $s = '';
  foreach ($itens as $i) $s .= '<div class="hb"><div class="hr"><span>' . $i[0] . '</span><b>' . $i[2] . '</b></div><div class="hf"><i style="width:' . max(2, round($i[1] / $mx * 100)) . '%;background:' . $cor . '"></i></div></div>';
  return $s;
}
uasort($posts, function ($a, $b) { return strcmp($b['nome'], $a['nome']) ?: strcmp($a['plataforma'], $b['plataforma']); });
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Resultados · Odontomari</title>
<style>
:root{--red:#b8121b;--ink:#1d1d1f;--mute:#6b6b70;--bg:#f6f6f7;--line:#e4e4e7;--ok:#1e7a3c}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
header{background:var(--red);color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}header p{margin:4px 0 0;opacity:.9;font-size:14px}
main{max-width:640px;margin:0 auto;padding:16px}h2{font-size:16px;margin:24px 0 10px}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;margin-bottom:12px}.card h3{margin:0 0 6px;font-size:15px}
.ex{background:#fff4e5;border:2px dashed #e0a000;color:#8a4b00;border-radius:12px;padding:12px 14px;margin-bottom:14px;font-size:14px;line-height:1.45}
.res{background:#fff;border-left:5px solid var(--red);border-radius:12px;padding:14px 16px;margin-bottom:14px;line-height:1.6;font-size:15px;border-top:1px solid var(--line);border-right:1px solid var(--line);border-bottom:1px solid var(--line)}.res p{margin:0 0 4px}
.kpis{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px}
.kpi{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px}.kpi span{font-size:12px;color:var(--mute)}.kpi b{display:block;font-size:26px;margin:2px 0;letter-spacing:-.5px}.kpi small{font-size:12px;color:var(--mute)}
.up{color:var(--ok)!important;font-weight:700}.dn{color:var(--red)!important;font-weight:700}
svg{width:100%;height:auto;display:block}
.leg{display:flex;gap:14px;font-size:12px;color:var(--mute);margin-top:6px}.leg i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px}
.hb{margin:10px 0}.hr{display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;gap:8px}.hf{height:10px;background:#efeff1;border-radius:6px;overflow:hidden}.hf i{display:block;height:100%;border-radius:6px}
.funil{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;text-align:center}.funil div{background:#f6f6f7;border-radius:10px;padding:10px 2px}.funil b{display:block;font-size:20px}.funil span{font-size:11px;color:var(--mute)}
.grade{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-top:8px;text-align:center}.grade div{background:#f6f6f7;border-radius:8px;padding:6px 2px}.grade b{display:block;font-size:15px}.grade span{font-size:11px;color:var(--mute)}
.plat{display:inline-block;font-size:12px;font-weight:700;padding:2px 9px;border-radius:20px;margin-right:6px;color:#fff}
.vazio{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;text-align:center;color:var(--mute);line-height:1.6}.vazio a{color:var(--red);font-weight:700}
.nota{font-size:12px;color:var(--mute);margin:8px 0 0;line-height:1.4}small.q{color:var(--mute)}
<?= soc_nav_css() ?>
</style></head><body>
<header><h1>Resultados</h1><p>Instagram, Facebook e TikTok · números enviados pelo Muse</p></header>
<?= $protegida ? soc_nav('resultados') : '' ?>
<main>
<?php if (!$protegida): ?>
  <div class="vazio"><b>Página ainda sem senha.</b> Ela só funciona com a pasta protegida no cPanel.</div>
<?php elseif (!$tem): ?>
  <div class="vazio">Ainda não chegou nenhum número.<br>O Muse envia uma vez por dia, depois que os primeiros posts forem publicados.<br><br><a href="?exemplo=1">Ver o modelo com números de exemplo</a></div>
<?php else: ?>
  <?php if ($exemplo): ?><div class="ex"><b>MODELO COM NÚMEROS DE EXEMPLO.</b> Nada aqui é real: serve só para você ver como o painel vai ficar. <a href="resultados.php">Voltar aos números reais</a></div><?php endif; ?>
  <?php if ($resumo): ?><div class="res"><?php foreach ($resumo as $r): ?><p><?= $r ?></p><?php endforeach; ?></div><?php endif; ?>

  <div class="kpis">
    <div class="kpi"><span>Visualizações (7 dias)</span><b><?= $n0($s7['vis']) ?></b><small><?= $s7['posts'] ?> publicações</small></div>
    <div class="kpi"><span>Seguidores (as 3 redes)</span><b><?= $n0($segTotal ?: null) ?></b><small class="<?= $dTotal > 0 ? 'up' : ($dTotal < 0 ? 'dn' : '') ?>"><?= $dTotal ? ($dTotal > 0 ? '▲ +' : '▼ ') . $n0($dTotal) . ' em 7 dias' : 'sem variação medida' ?></small></div>
    <div class="kpi"><span>Engajamento (7 dias)</span><b><?= $s7['vis'] ? $pct($s7['eng'] / $s7['vis']) : '—' ?></b><small>curtidas, comentários, compart. e salvos ÷ visualizações</small></div>
    <div class="kpi"><span>Comentários</span><b><?= $n0($com['rec']) ?></b><small><?= $com['pend'] ? '<span class="dn">' . $com['pend'] . ' esperando sua aprovação</span>' : 'nenhum esperando aprovação' ?></small></div>
  </div>

  <h2>Seguidores por dia</h2>
  <div class="card"><h3><span class="plat" style="background:<?= $COR['instagram'] ?>">Instagram</span><?= $n0($segIg) ?></h3><?= g_linha($perfis['instagram'] ?? [], $COR['instagram'], 'seguidores') ?></div>
  <div class="card"><h3><span class="plat" style="background:<?= $COR['tiktok'] ?>">TikTok</span><?= $n0($segTk) ?></h3><?= g_linha($perfis['tiktok'] ?? [], $COR['tiktok'], 'seguidores') ?></div>

  <div class="card"><h3><span class="plat" style="background:<?= $COR['facebook'] ?>">Facebook</span><?= $n0($segFb) ?></h3><?= g_linha($perfis['facebook'] ?? [], $COR['facebook'], 'seguidores') ?></div> <h2>Visualizações dos últimos posts</h2>
  <div class="card"><?= g_barras($posts, $COR) ?><div class="leg"><span><i style="background:<?= $COR['instagram'] ?>"></i>Instagram</span><span><i style="background:<?= $COR['tiktok'] ?>"></i>TikTok</span><span><i style="background:<?= $COR['facebook'] ?>"></i>Facebook</span></div></div>

  <?php if ($temas): ?><h2>Quais temas rendem mais</h2>
    <div class="card"><?php $it = []; foreach ($temas as $t) $it[] = [$e($bonito($t['tema'])) . ' <small class="q">(' . $t['n'] . ')</small>', $t['media'], $n0(round($t['media']))]; echo g_hbar($it, '#b8121b'); ?>
      <p class="nota">Média de visualizações por post (entre parênteses, quantos posts). <?= count($posts) < 20 ? 'Com poucos posts a conta engana: só tire conclusão com uns 10 posts por tema.' : '' ?></p></div>
  <?php endif; ?>

  <h2>Comparação entre as redes</h2>
  <div class="card"><?php $it = []; foreach ($plat as $pl => $d) if ($d['n']) $it[] = [soc_plat($pl) . ' <small class="q">(' . $d['n'] . ' posts)</small>', $d['vis'] / $d['n'], $n0(round($d['vis'] / $d['n']))]; ?>
    <?= g_hbar([$it[0] ?? null] ? array_filter($it) : [], '#7a7a80') ?><p class="nota">Média de visualizações por post em cada rede.</p></div>

  <h2>Comentários</h2>
  <div class="card"><div class="funil"><div><b><?= $n0($com['rec']) ?></b><span>recebidos</span></div><div><b><?= $n0($com['pend']) ?></b><span>aguardando você</span></div><div><b><?= $n0($com['apr']) ?></b><span>aprovados</span></div><div><b><?= $n0($com['env']) ?></b><span>respondidos</span></div></div></div>

  <h2>Cada post</h2>
  <?php foreach ($posts as $p): $dias = max(0, (int)$hoje->diff(new DateTime(substr($p['nome'], 0, 10), $tz))->days); ?>
    <div class="card"><h3><span class="plat" style="background:<?= $e($COR[$p['plataforma']] ?? '#999') ?>"><?= $e(soc_plat($p['plataforma'])) ?></span><?= $e($bonito($tema($p['nome']))) ?></h3>
      <small class="q"><?= $e(date('d/m/Y', strtotime(substr($p['nome'], 0, 10)))) ?> · <?= $dias ?> dia(s)<?= !empty($p['url']) ? ' · <a href="' . $e($p['url']) . '" target="_blank" rel="noopener">abrir</a>' : '' ?></small>
      <div class="grade">
        <div><b><?= $n0($p['visualizacoes']) ?></b><span>visualiz.</span></div><div><b><?= $n0($p['curtidas']) ?></b><span>curtidas</span></div>
        <div><b><?= $n0($p['comentarios']) ?></b><span>coment.</span></div><div><b><?= $n0($p['compartilhamentos']) ?></b><span>compart.</span></div>
        <div><b><?= $n0($p['salvamentos']) ?></b><span>salvos</span></div><div><b><?= $n0($p['alcance']) ?></b><span>alcance</span></div>
        <div><b><?= $n0($p['novos_seguidores']) ?></b><span>novos seg.</span></div><div><b><?= $p['tempo_medio_assistido_s'] === null ? '—' : $e($p['tempo_medio_assistido_s']) . 's' ?></b><span>tempo médio</span></div>
      </div></div>
  <?php endforeach; ?>
  <p class="nota">"—" quer dizer que a rede não mostra esse número (não é zero). Posts recentes ainda crescem: compare posts com a mesma idade.<?= $ultimo ? ' Último envio do Muse: ' . $e(date('d/m/Y', strtotime($ultimo))) . '.' : '' ?></p>
<?php endif; ?>
</main></body></html>
