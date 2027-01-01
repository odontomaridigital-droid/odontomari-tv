<?php
/* Histórico: data e hora de cada decisão, e conferência do que está aparecendo (TV e redes) contra as aprovações.
   Só mostra; não muda nada. Cada decisão é gravada pelo index.php (soc_reg_gravar em _social.php). */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';
require __DIR__ . '/_social.php';
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
function his_json($f) { $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null; return is_array($j) ? $j : []; }

$CARDS = ['card-escovacao' => 'Escove os dentes por 2 minutos, 3 vezes ao dia', 'card-fio-dental' => 'O fio dental limpa onde a escova não alcança',
          'card-gengiva' => 'Gengiva sangrando ao escovar?', 'card-6-meses' => 'Visite o dentista pelo menos a cada 6 meses'];
$FIXOS_LIVRES = ['Moldagem sem massa: seu sorriso escaneado em 3D', 'Impressoras 3D aqui mesmo, na clínica', 'Do escaneamento à peça pronta'];
$reg = []; $tv = []; $livres = []; $redes = []; $semGithub = false; $ultimoEnvio = null;

if ($protegida) {
  $tvDir = dirname(__DIR__);
  $ap = his_json("$tvDir/aprovacoes.json");
  $aprovados = $ap['aprovados'] ?? [];
  $reg = soc_reg_ler($ap['historico'] ?? []);
  $ctx = stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: odontomari-tv\r\n"]]);
  $txt = @file_get_contents('https://raw.githubusercontent.com/odontomaridigital-droid/odontomari-tv/main/conteudo.json?t=' . time(), false, $ctx);
  $cont = $txt ? json_decode($txt, true) : null;
  if (!is_array($cont)) { $cont = []; $semGithub = true; }
  $hoje = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
  $noAr = function ($i) use ($hoje) { return (empty($i['de']) || $i['de'] <= $hoje) && (empty($i['ate']) || $i['ate'] >= $hoje); };

  // última decisão de cada peça
  $ultima = [];
  foreach ($reg as $h) if (!isset($ultima[$h['id']])) $ultima[$h['id']] = $h;
  $titulos = $CARDS; $nomeId = [];
  foreach ($cont['aguardando_aprovacao'] ?? [] as $i) {
    if (empty($i['id'])) continue;
    $titulos[$i['id']] = $i['titulo'] ?? '';
    if (!empty($i['social']['nome'])) $nomeId[$i['social']['nome']] = $i['id'];
  }
  foreach (soc_mapa_ler() as $id => $n) $nomeId[$n] = $nomeId[$n] ?? $id;
  $titulo = function ($id) use ($titulos) {
    if (!empty($titulos[$id])) return $titulos[$id];
    $t = preg_replace('/\.(mp4|webm|jpe?g|png|webp)$/i', '', rawurldecode(preg_replace('#^(muse:|social-|post-|clinica-|robo-|videos/|imagens/)#', '', $id)));
    $t = preg_replace('/^(\d{4}-\d{2}-\d{2}|\d+)-/', '', $t);
    return ucfirst(str_replace('-', ' ', $t));
  };

  // o que a TV mostra hoje (mesmas regras do index.html da TV)
  $livreSaude = array_merge($aprovados, $cont['aprovados_saude'] ?? []);
  $poe = function ($id, $tit) use (&$tv, $ultima) {
    $u = $ultima[$id] ?? null;
    $tv[] = ['titulo' => $tit, 'ok' => $u && $u['acao'] === 'aprovar', 'quando' => $u['quando'] ?? '', 'quem' => $u['quem'] ?? ''];
  };
  foreach (array_keys($CARDS) as $id) if (in_array($id, $livreSaude, true)) $poe($id, $titulo($id));
  foreach (array_merge($cont['itens'] ?? [], $cont['aguardando_aprovacao'] ?? []) as $i) {
    if (!$noAr($i)) continue;
    if (empty($i['saude'])) $livres[] = $i['titulo'] ?? '';
    elseif (($i['aprovado'] ?? false) === true || in_array($i['id'] ?? '', $livreSaude, true)) $poe($i['id'] ?? '', $i['titulo'] ?? '');
  }
  foreach (his_json("$tvDir/muse-tv.json")['itens'] ?? [] as $i) if ($noAr($i)) $poe($i['id'] ?? '', $titulo($i['id'] ?? ''));
  foreach (soc_videos_pasta() as $v) if (in_array($v['id'], $livreSaude, true)) $poe($v['id'], $v['titulo']);
  foreach (glob("$tvDir/imagens/*") ?: [] as $f) { $id = 'imagens/' . basename($f); if (in_array($id, $livreSaude, true)) $poe($id, $titulo($id)); }

  // publicado nas redes (o Muse informa uma vez por dia) x aprovações
  $posts = []; $arqs = glob(soc_raiz() . '/metricas/*.json') ?: []; sort($arqs);
  foreach ($arqs as $f) foreach (his_json($f)['posts'] ?? [] as $p) $posts[$p['nome']][$p['plataforma']] = $p;
  $ultimoEnvio = $arqs ? basename(end($arqs), '.json') : null;
  krsort($posts);
  foreach ($posts as $nome => $pls) {
    $u = null;
    foreach (array_filter([$nomeId[$nome] ?? '', "muse:$nome", "social-$nome", "post-$nome"]) as $id) if (isset($ultima[$id])) { $u = $ultima[$id]; break; }
    $pub = [];
    foreach ($pls as $pl => $p) $pub[] = soc_plat($pl) . (soc_data_hora($p['publicado_em'] ?? '') !== '' ? ' em ' . soc_data_hora($p['publicado_em']) : '');
    $cedo = false;
    if ($u && $u['acao'] === 'aprovar') foreach ($pls as $p) if (!empty($p['publicado_em']) && ($t = strtotime($p['publicado_em'])) && $t < strtotime($u['quando'] ?? '')) $cedo = true;
    $redes[] = ['titulo' => $titulo("muse:$nome"), 'pub' => implode(' · ', $pub), 'u' => $u, 'ok' => $u && $u['acao'] === 'aprovar' && !$cedo, 'cedo' => $cedo];
  }
  usort($tv, function ($a, $b) { return [$a['ok'], $b['quando']] <=> [$b['ok'], $a['quando']]; });
  usort($redes, function ($a, $b) { return $a['ok'] <=> $b['ok']; });
}
$ACAO = ['aprovar' => ['s', 'Aprovado'], 'recusar' => ['n', 'Recusado'], 'desfazer' => ['d', 'Desfeito']];
$por = function ($q) use ($e) { return $q !== '' && $q !== null ? ' · usuário ' . $e($q) : ''; };
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Histórico de aprovações · Odontomari</title>
<style>
:root{--red:#b8121b;--ink:#1d1d1f;--mute:#6b6b70;--bg:#f6f6f7;--line:#e4e4e7;--ok:#1e7a3c}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
header{background:var(--red);color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}header p{margin:4px 0 0;opacity:.9;font-size:14px}
main{max-width:640px;margin:0 auto;padding:16px}h2{font-size:17px;margin:26px 0 4px}.sub{margin:0 0 10px;color:var(--mute);font-size:14px;line-height:1.45}
.l{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin-bottom:8px;font-size:15px;line-height:1.4;overflow-wrap:anywhere}
.l.al{border:2px solid #e0a000;background:#fff9ee}.l small{display:block;color:var(--mute);font-size:13px;margin-top:3px}
.s{color:var(--ok)}.n{color:var(--red)}.d{color:var(--mute)}.a{color:#8a4b00}
.aviso{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:14px;line-height:1.5}
input{width:100%;padding:11px;border:1px solid var(--line);border-radius:10px;font:inherit;margin-bottom:10px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 12px;font-size:14px;line-height:1.5}summary{cursor:pointer;font-weight:600}
</style><style><?= soc_nav_css() ?></style></head><body>
<header><h1>Histórico de aprovações</h1><p>Odontomari · dia e hora de cada decisão</p></header>
<?= $protegida ? soc_nav('historico') : '' ?>
<main>
<?php if (!$protegida): ?>
  <div class="aviso"><b>Página sem senha.</b> Ela só funciona com a pasta <b>tv/aprovar</b> protegida no cPanel.</div>
<?php else: ?>
  <?php if ($semGithub): ?><div class="aviso">Não consegui ler o conteúdo do GitHub agora. A lista da TV pode estar incompleta.</div><?php endif; ?>

  <h2>Aparecendo na TV hoje</h2>
  <p class="sub"><?= count($tv) ?> peças que precisam de aprovação.<?php $f = count(array_filter($tv, function ($x) { return !$x['ok']; })); ?> <?= $f ? "<b class=\"a\">$f sem aprovação registrada.</b>" : 'Todas têm aprovação registrada.' ?></p>
  <?php foreach ($tv as $x): ?>
    <div class="l<?= $x['ok'] ? '' : ' al' ?>"><?= $e($x['titulo']) ?><small><?= $x['ok'] ? '<b class="s">Aprovado</b> em ' . $e(soc_data_hora($x['quando'])) . $por($x['quem']) : '<b class="a">Sem aprovação registrada</b>' ?></small></div>
  <?php endforeach; ?>
  <details><summary><?= count($livres) + count($FIXOS_LIVRES) ?> peças que entram na TV sem aprovação, pela regra atual</summary>
    <p class="sub" style="margin-top:8px">Curiosidades, frases e avisos que não falam de saúde, e os cards fixos da clínica.</p>
    <?php foreach (array_merge($FIXOS_LIVRES, $livres) as $t): ?><div>• <?= $e($t) ?></div><?php endforeach; ?></details>

  <h2>Publicado nas redes</h2>
  <p class="sub"><?= $ultimoEnvio ? 'Conforme o último envio do Muse, de ' . $e(implode('/', array_reverse(explode('-', $ultimoEnvio)))) . '.' : 'O Muse ainda não enviou a lista de publicações.' ?></p>
  <?php foreach ($redes as $x): $u = $x['u']; ?>
    <div class="l<?= $x['ok'] ? '' : ' al' ?>"><?= $e($x['titulo']) ?><small><?= $e($x['pub']) ?></small><small><?php
      if (!$u) echo '<b class="a">Não achei aprovação com esse nome</b>';
      elseif ($u['acao'] === 'aprovar') echo '<b class="s">Aprovado</b> em ' . $e(soc_data_hora($u['quando'])) . $por($u['quem'] ?? '') . ($x['cedo'] ? ' <b class="a">· publicado antes da aprovação</b>' : '');
      else echo '<b class="a">' . $ACAO[$u['acao']][1] . '</b> em ' . $e(soc_data_hora($u['quando'])) . $por($u['quem'] ?? '');
    ?></small></div>
  <?php endforeach; ?>

  <h2>Todas as decisões</h2>
  <p class="sub"><?= count($reg) ?> registros, do mais novo para o mais antigo. O usuário aparece nas decisões tomadas depois que esta página entrou no ar.</p>
  <input id="b" type="search" placeholder="Procurar pelo nome" aria-label="Procurar pelo nome">
  <?php foreach ($reg as $h): $a = $ACAO[$h['acao'] ?? ''] ?? ['d', $h['acao'] ?? '']; ?>
    <div class="l r"><b class="<?= $a[0] ?>"><?= $e($a[1]) ?></b> · <?= $e($titulo($h['id'])) ?>
      <small><?= $e(soc_data_hora($h['quando'] ?? '')) . $por($h['quem'] ?? '') . (!empty($h['junto_com']) ? ' · decidido junto com a outra versão do mesmo vídeo' : '') ?></small>
      <?php if (!empty($h['motivo'])): ?><small>Motivo: <?= $e($h['motivo']) ?></small><?php endif; ?></div>
  <?php endforeach; ?>
  <script>
  document.getElementById('b').addEventListener('input', function () {
    var q = this.value.toLowerCase();
    document.querySelectorAll('.r').forEach(function (x) { x.hidden = x.textContent.toLowerCase().indexOf(q) < 0; });
  });
  </script>
<?php endif; ?>
</main></body></html>
