<?php
/* Resultados dos posts nas redes: o Muse envia os números uma vez por dia (servidor/api-social/metricas.php).
   Esta página só mostra: o que foi publicado, quanto rendeu e quais temas estão indo melhor. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';
require __DIR__ . '/_social.php';
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$n0 = function ($v) { return $v === null ? '—' : number_format((float)$v, 0, ',', '.'); };

$arqs = $protegida ? (glob(soc_raiz() . '/metricas/*.json') ?: []) : [];
sort($arqs);
$posts = []; $perfis = [];            // posts: último valor de cada nome+plataforma; perfis: série por plataforma
foreach ($arqs as $f) {
  $dia = basename($f, '.json');
  $j = json_decode((string)file_get_contents($f), true);
  if (!is_array($j)) continue;
  foreach ($j['perfil'] ?? [] as $pl => $d) $perfis[$pl][$dia] = $d;
  foreach ($j['posts'] ?? [] as $p) { $p['_dia'] = $dia; $posts[$p['plataforma'] . '|' . $p['nome']] = $p; }
}
$hoje = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
$tema = function ($nome) { return preg_replace(['/^\d{4}-\d{2}-\d{2}-/', '/-fixo$/'], '', $nome); };
$temas = [];
foreach ($posts as $p) {
  $t = $tema($p['nome']);
  $a = &$temas[$t];
  if (!$a) $a = ['tema' => $t, 'posts' => 0, 'vis' => 0, 'cur' => 0, 'com' => 0, 'comp' => 0, 'sal' => 0];
  $a['posts']++; $a['vis'] += (int)$p['visualizacoes']; $a['cur'] += (int)$p['curtidas'];
  $a['com'] += (int)$p['comentarios']; $a['comp'] += (int)$p['compartilhamentos']; $a['sal'] += (int)$p['salvamentos'];
  unset($a);
}
$temas = array_values($temas);
usort($temas, function ($a, $b) { return ($b['vis'] / max(1, $b['posts'])) <=> ($a['vis'] / max(1, $a['posts'])); });
uasort($posts, function ($a, $b) { return strcmp($b['nome'], $a['nome']); });
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Resultados · Odontomari</title>
<style>
:root{--red:#b8121b;--ink:#1d1d1f;--mute:#6b6b70;--bg:#f6f6f7;--line:#e4e4e7;--ok:#1e7a3c}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
header{background:var(--red);color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}header p{margin:4px 0 0;opacity:.9;font-size:14px}
main{max-width:640px;margin:0 auto;padding:16px}h2{font-size:16px;margin:22px 0 10px}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;margin-bottom:12px}
.card h3{margin:0 0 6px;font-size:15px}.card small{color:var(--mute)}
.grade{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-top:8px;text-align:center}
.grade div{background:#f6f6f7;border-radius:8px;padding:6px 2px}.grade b{display:block;font-size:16px}.grade span{font-size:11px;color:var(--mute)}
.plat{display:inline-block;font-size:12px;font-weight:700;padding:2px 9px;border-radius:20px;background:#eee;margin-right:6px}.plat.instagram{background:#fde7f1;color:#a3174f}.plat.tiktok{background:#e6f7f7;color:#0b6b6b}
.vazio{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;text-align:center;color:var(--mute);line-height:1.5}
.rank{display:flex;justify-content:space-between;gap:8px;padding:9px 0;border-bottom:1px solid var(--line);font-size:14px}.rank:last-child{border:0}
.nota{font-size:12px;color:var(--mute);margin-top:8px;line-height:1.4}
<?= soc_nav_css() ?>
</style></head><body>
<header><h1>Resultados</h1><p>Instagram e TikTok · números enviados pelo Muse</p></header>
<?= $protegida ? soc_nav('resultados') : '' ?>
<main>
<?php if (!$protegida): ?>
  <div class="vazio"><b>Página ainda sem senha.</b> Ela só funciona com a pasta protegida no cPanel.</div>
<?php elseif (!$arqs): ?>
  <div class="vazio">Ainda não chegou nenhum número.<br>O Muse envia uma vez por dia, depois que os primeiros posts forem publicados.</div>
<?php else: ?>
  <p class="nota">Último envio do Muse: <b><?= $e(date('d/m/Y', strtotime(basename(end($arqs), '.json')))) ?></b>. Números de posts recentes ainda crescem: compare posts com a mesma idade.</p>
  <?php if ($perfis): ?><h2>Perfis</h2>
    <?php foreach ($perfis as $pl => $serie): ksort($serie); $dias = array_keys($serie); $ult = $serie[end($dias)]; $prim = $serie[$dias[0]]; ?>
      <div class="card"><h3><span class="plat <?= $e($pl) ?>"><?= $e(soc_plat($pl)) ?></span></h3>
        <div class="grade">
          <?php foreach ($ult as $k => $v): ?><div><b><?= $n0($v) ?></b><span><?= $e(str_replace('_', ' ', $k)) ?></span></div><?php endforeach; ?>
        </div>
        <?php if (isset($ult['seguidores'], $prim['seguidores']) && count($dias) > 1): $d = $ult['seguidores'] - $prim['seguidores']; ?>
          <p class="nota">Seguidores desde <?= $e(date('d/m', strtotime($dias[0]))) ?>: <b><?= ($d >= 0 ? '+' : '') . $n0($d) ?></b></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($temas): ?><h2>Quais temas rendem mais (média de visualizações por post)</h2>
    <div class="card">
      <?php foreach ($temas as $t): ?><div class="rank"><span><?= $e(str_replace('-', ' ', $t['tema'])) ?><br><small><?= $t['posts'] ?> post(s) · <?= $n0($t['cur']) ?> curtidas · <?= $n0($t['com']) ?> coment. · <?= $n0($t['comp']) ?> compart.</small></span><b><?= $n0(round($t['vis'] / max(1, $t['posts']))) ?></b></div><?php endforeach; ?>
      <p class="nota">Com poucos posts a conta engana. Só vale tirar conclusão depois de uns 10 posts publicados.</p>
    </div>
  <?php endif; ?>

  <h2>Cada post</h2>
  <?php foreach ($posts as $p): $dias = $p['publicado_em'] ? max(0, (int)$hoje->diff(new DateTime(substr($p['publicado_em'], 0, 10)))->days) : null; ?>
    <div class="card"><h3><span class="plat <?= $e($p['plataforma']) ?>"><?= $e(soc_plat($p['plataforma'])) ?></span><?= $e(str_replace('-', ' ', $tema($p['nome']))) ?></h3>
      <small>Publicado em <?= $e($p['publicado_em'] ? date('d/m/Y', strtotime(substr($p['publicado_em'], 0, 10))) : substr($p['nome'], 0, 10)) ?><?= $dias !== null ? ' · ' . $dias . ' dia(s)' : '' ?><?= $p['url'] ? ' · <a href="' . $e($p['url']) . '" target="_blank" rel="noopener">abrir</a>' : '' ?></small>
      <div class="grade">
        <div><b><?= $n0($p['visualizacoes']) ?></b><span>visualiz.</span></div><div><b><?= $n0($p['curtidas']) ?></b><span>curtidas</span></div>
        <div><b><?= $n0($p['comentarios']) ?></b><span>coment.</span></div><div><b><?= $n0($p['compartilhamentos']) ?></b><span>compart.</span></div>
        <div><b><?= $n0($p['salvamentos']) ?></b><span>salvos</span></div><div><b><?= $n0($p['alcance']) ?></b><span>alcance</span></div>
        <div><b><?= $n0($p['novos_seguidores']) ?></b><span>novos seg.</span></div><div><b><?= $p['tempo_medio_assistido_s'] === null ? '—' : $e($p['tempo_medio_assistido_s']) . 's' ?></b><span>tempo médio</span></div>
      </div>
    </div>
  <?php endforeach; ?>
  <p class="nota">"—" quer dizer que a plataforma não mostra esse número (não é zero).</p>
<?php endif; ?>
</main></body></html>
