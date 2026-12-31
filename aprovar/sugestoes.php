<?php
/* Sugestões de vídeos. A página (com senha) grava ../sugestoes.json, que o robô, os agentes e o Muse só leem.
   Eles respondem pelo que já têm: conteudo.json (robô e agentes) e temas.txt (Muse). */
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY');
session_start();
$protegida = ($_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '') !== '';
require __DIR__ . '/_social.php';
$url = getenv('CONTEUDO_URL') ?: 'https://raw.githubusercontent.com/odontomaridigital-droid/odontomari-tv/main/conteudo.json?t=' . time();
$ARQ = __DIR__ . '/../sugestoes.json';
$QUEM = ['tanto'=>'Tanto faz','robo'=>'Robô','agentes'=>'Agentes','muse'=>'Muse'];
$ONDE = ['tv'=>'TV','instagram'=>'Instagram','tiktok'=>'TikTok'];
$SIT = ['esperando'=>'Esperando','fazendo'=>'Fazendo','aprovar'=>'Para aprovar','aprovado'=>'Aprovado','publicado'=>'Publicado','recusado'=>'Recusado','jafeito'=>'Já feito'];
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$z = new DateTimeZone('America/Sao_Paulo'); $hoje = (new DateTime('now', $z))->format('Y-m-d');
function ler($f) { $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null; return is_array($j) ? $j : []; }
$conteudo = json_decode((string)@file_get_contents($url, false, stream_context_create(['http'=>['timeout'=>10,'header'=>"User-Agent: odontomari-tv\r\n"]])), true);
if (!is_array($conteudo)) $conteudo = [];
$temas = is_file(soc_raiz() . '/temas.txt') ? file(soc_raiz() . '/temas.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

// Ideias propostas: conteudo.json "ideias" (robô e agentes) e linhas "IDEIA | data | tema | onde | motivo" (Muse).
$ideias = [];
foreach ($conteudo['ideias'] ?? [] as $i) if (!empty($i['tema'])) $ideias[] = ['de'=>$i['de'] ?? 'robo', 'data'=>$i['data'] ?? $hoje, 'tema'=>$i['tema'], 'onde'=>(array)($i['onde'] ?? []), 'motivo'=>$i['motivo'] ?? '', 'tendencia'=>!empty($i['tendencia'])];
$ligados = []; $publicados = [];
foreach ($temas as $l) {
  $p = array_map('trim', explode('|', $l));
  if ($p[0] === 'IDEIA' && !empty($p[2])) $ideias[] = ['de'=>'muse', 'data'=>$p[1], 'tema'=>$p[2], 'onde'=>array_map('trim', explode(',', strtolower($p[3] ?? ''))), 'motivo'=>$p[4] ?? '', 'tendencia'=>stripos($p[4] ?? '', 'tend') === 0];
  if ($p[0] === 'SUGESTAO' && !empty($p[2])) $ligados[$p[1]] = $p[2];
  if ($p[0] === 'PUBLICADO' && !empty($p[2])) foreach (explode(',', strtolower($p[2])) as $rede) $publicados[$p[1]][trim($rede)] = true;
}
foreach ($ideias as $k => $i) $ideias[$k]['id'] = substr(md5($i['de'] . '|' . $i['data'] . '|' . $i['tema']), 0, 12);

if (empty($_SESSION['tok'])) $_SESSION['tok'] = bin2hex(random_bytes(16));

// IA que organiza o que foi falado. A chave fica fora do site, em gemini-chave.txt.
$arqChave = dirname(__DIR__, 2) . '/gemini-chave.txt';
$chave = is_file($arqChave) ? trim((string)file_get_contents($arqChave)) : '';
if (!preg_match('/^[A-Za-z0-9_.\-]{20,200}$/', $chave)) $chave = '';
function organizar($fala, $chave, $titulos) {
  $pedido = "Você organiza sugestões de vídeos curtos de uma dentista. A fala abaixo foi ditada e pode ter erros e vícios de linguagem. "
    . "Responda só JSON: {\"tema\":\"título curto\",\"mostrar\":\"uma ou duas frases sobre o que o vídeo deve mostrar\",\"onde\":[],\"parecido\":0}. "
    . "Em \"parecido\" ponha o número do título da lista abaixo que trata do MESMO assunto da fala; se nenhum for o mesmo assunto, ponha 0. Palavra em comum não basta. "
    . "Em \"onde\" use \"tv\", \"instagram\" e \"tiktok\" só se a pessoa disser onde quer; senão deixe vazio. "
    . "Não invente fatos, números nem pedidos que ela não fez. Português do Brasil simples.\nLista:\n";
  foreach ($titulos as $n => $t) $pedido .= ($n + 1) . '. ' . $t . "\n";
  $pedido .= 'Fala: ' . $fala;
  $corpo = json_encode(['contents'=>[['parts'=>[['text'=>$pedido]]]], 'generationConfig'=>['responseMimeType'=>'application/json']], JSON_UNESCAPED_UNICODE);
  $base = getenv('GEMINI_URL') ?: 'https://generativelanguage.googleapis.com/v1beta/models/';
  $erro = 'sem resposta';
  foreach (['gemini-3.1-flash-lite', 'gemini-flash-latest'] as $modelo) {
    $r = @file_get_contents($base . $modelo . ':generateContent', false, stream_context_create(['http'=>['method'=>'POST', 'timeout'=>20, 'ignore_errors'=>true, 'header'=>"Content-Type: application/json\r\nx-goog-api-key: $chave\r\n", 'content'=>$corpo]]));
    $j = json_decode((string)$r, true);
    $t = json_decode((string)($j['candidates'][0]['content']['parts'][0]['text'] ?? ''), true);
    if (!empty($t['tema']) && is_string($t['tema'])) return ['parecido'=>(int)($t['parecido'] ?? 0), 'tema'=>$t['tema'], 'mostrar'=>is_string($t['mostrar'] ?? null) ? $t['mostrar'] : '', 'onde'=>array_values(array_intersect((array)($t['onde'] ?? []), ['tv','instagram','tiktok']))];
    $erro = 'erro ' . (int)($j['error']['code'] ?? 0);
  }
  return ['erro'=>$erro];
}
if ($protegida && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'interpretar') {
  header('Content-Type: application/json; charset=utf-8');
  $fala = mb_substr(trim((string)($_POST['texto'] ?? '')), 0, 1000, 'UTF-8');
  if (!hash_equals($_SESSION['tok'], (string)($_POST['tok'] ?? '')) || $fala === '' || $chave === '') { echo json_encode(['erro'=>'recarregue a página']); exit; }
  $titulos = [];
  foreach (array_slice((array)json_decode((string)($_POST['lista'] ?? ''), true), 0, 150) as $t) $titulos[] = mb_substr(preg_replace('/\s+/u', ' ', is_string($t) ? $t : ''), 0, 150, 'UTF-8');
  echo json_encode(organizar($fala, $chave, $titulos), JSON_UNESCAPED_UNICODE); exit;
}
if ($protegida && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $msg = 'Nada mudou.';
  if (hash_equals($_SESSION['tok'], (string)($_POST['tok'] ?? ''))) {
    $h = fopen($ARQ, 'c+');
    if ($h) {
      flock($h, LOCK_EX);
      $d = json_decode(stream_get_contents($h), true); if (!is_array($d)) $d = [];
      $d += ['seq'=>0, 'pedidos'=>[], 'ideias_vistas'=>[]];
      $acao = $_POST['acao'] ?? ''; $id = (string)($_POST['id'] ?? '');
      $novo = function ($texto, $quem, $onde) use (&$d, $z) {
        $d['seq']++; array_unshift($d['pedidos'], ['id'=>'s' . $d['seq'], 'texto'=>$texto, 'quem'=>$quem, 'onde'=>array_values($onde), 'criado'=>(new DateTime('now', $z))->format('c')]);
      };
      if ($acao === 'novo') {
        $texto = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['texto'] ?? ''))), 0, 300, 'UTF-8');
        $onde = array_intersect((array)($_POST['onde'] ?? []), array_keys($ONDE));
        $quem = isset($QUEM[$_POST['quem'] ?? '']) ? $_POST['quem'] : 'tanto';
        if ($texto === '' || !$onde) $msg = 'Não anotei: escreva o tema e marque onde vai.';
        else { $novo($texto, $quem, $onde); $msg = 'Sugestão anotada.'; }
      } elseif ($acao === 'apagar') {
        $d['pedidos'] = array_values(array_filter($d['pedidos'], function ($p) use ($id) { return $p['id'] !== $id; })); $msg = 'Sugestão apagada.';
      } elseif ($acao === 'quero' || $acao === 'agoranao') {
        foreach ($ideias as $i) if ($i['id'] === $id && !isset($d['ideias_vistas'][$id])) {
          $d['ideias_vistas'][$id] = $acao;
          if ($acao === 'quero') $novo($i['tema'], $i['de'], $i['onde']);
          $msg = $acao === 'quero' ? 'Ideia pedida.' : 'Guardada. Pode voltar outro dia.';
        }
      }
      ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); fflush($h); flock($h, LOCK_UN); fclose($h); @chmod($ARQ, 0644);
    } else $msg = 'Não consegui gravar.';
  }
  header('Location: sugestoes.php?ok=' . urlencode($msg)); exit;
}
$dados = ler($ARQ); $pedidos = $dados['pedidos'] ?? []; $vistas = $dados['ideias_vistas'] ?? [];
$aprov = ler(__DIR__ . '/../aprovacoes.json'); $ok = $aprov['aprovados'] ?? []; $nao = $aprov['recusados'] ?? [];
$sit = function ($id) use ($ok, $nao) { return in_array($id, $ok, true) ? 'aprovado' : (in_array($id, $nao, true) ? 'recusado' : 'aprovar'); };
$dataDe = function ($s) { return preg_match('/\d{4}-\d{2}-\d{2}/', (string)$s, $m) ? $m[0] : ''; };

// Tudo o que já foi feito (para a lista e para o aviso de tema parecido).
$feitos = [];
foreach ($conteudo['aguardando_aprovacao'] ?? [] as $it) {
  if (empty($it['id']) || empty($it['titulo'])) continue;
  $social = !empty($it['social']); $soRedes = $social && strpos((string)($it['tag'] ?? ''), 'Só Insta') === 0;
  $onde = $soRedes ? ['instagram','tiktok'] : ($social ? ['tv','instagram','tiktok'] : ['tv']);
  $feitos[] = ['titulo'=>preg_replace('/^\([^)]*\)\s*/u', '', $it['titulo']), 'data'=>$dataDe($it['social']['nome'] ?? $it['id']), 'sit'=>$sit($it['id']), 'quem'=>strpos($it['id'], 'robo-') === 0 ? 'robo' : 'agentes', 'onde'=>$onde, 'src'=>$it['src'] ?? '', 'sug'=>$it['sugestao'] ?? '', 'nome'=>$it['social']['nome'] ?? '', 'id'=>$it['id']];
}
foreach ($temas as $l) {
  $p = array_map('trim', explode('|', $l));
  if (count($p) < 3 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $p[0])) continue;
  $s = $p[3] ?? '';
  $pal = function ($t) { return array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($t, 'UTF-8')), function ($w) { return mb_strlen($w, 'UTF-8') > 4; }); };
  foreach ($feitos as $f) if ($f['data'] === $p[0] && array_intersect($pal($f['titulo']), $pal($p[2]))) continue 2;
  $feitos[] = ['titulo'=>$p[2], 'data'=>$p[0], 'sit'=>stripos($s, 'recus') === 0 ? 'recusado' : (stripos($s, 'aguard') === 0 ? 'aprovar' : 'aprovado'), 'quem'=>stripos($p[1], 'muse') === 0 ? 'muse' : 'robo', 'onde'=>[], 'src'=>'', 'sug'=>'', 'nome'=>'', 'id'=>''];
}
usort($feitos, function ($a, $b) { return strcmp($b['data'], $a['data']); });

// Situação de cada pedido.
foreach ($pedidos as $k => $p) {
  $s = 'esperando'; $obs = ''; $link = ''; $dest = [];
  $r = $conteudo['sugestoes_respostas'][$p['id']] ?? null;
  if ($r) { $s = ($r['situacao'] ?? '') === 'ja_feito' ? 'jafeito' : 'fazendo'; $obs = $r['obs'] ?? ''; }
  $nome = $ligados[$p['id']] ?? '';
  foreach ($feitos as $f) if ($f['sug'] === $p['id']) { $s = $f['sit']; $link = $f['src']; $nome = $f['nome']; if ($s === 'aprovado' && in_array('tv', $f['onde'], true) && $f['data'] <= $hoje) $dest['tv'] = true; break; }
  if ($s === 'esperando' || $s === 'fazendo') if ($nome !== '' && isset($ligados[$p['id']])) {
    $s = in_array('muse:' . $nome, $nao, true) || is_file(soc_raiz() . "/recusados/$nome.json") ? 'recusado' : (in_array('muse:' . $nome, $ok, true) ? 'aprovado' : 'aprovar');
  }
  foreach (($publicados[$nome] ?? []) as $rede => $x) $dest[$rede] = true;
  if ($s === 'aprovado' && $p['onde'] && !array_diff($p['onde'], array_keys($dest))) $s = 'publicado';
  $pedidos[$k] += ['sit'=>$s, 'obs'=>$obs, 'link'=>$link, 'dest'=>$dest];
}
// Ideias ainda sem resposta: até 5 por semana de cada um; tendências sem limite.
$semana = (new DateTime('-7 days', $z))->format('Y-m-d'); $conta = []; $novas = [];
usort($ideias, function ($a, $b) { return strcmp($b['data'], $a['data']); });
foreach ($ideias as $i) {
  if ($i['data'] < $semana) continue;
  if (!$i['tendencia']) { $conta[$i['de']] = ($conta[$i['de']] ?? 0) + 1; if ($conta[$i['de']] > 5) continue; }
  if (!isset($vistas[$i['id']])) $novas[] = $i;
}
$lista = []; foreach ($feitos as $f) $lista[] = ['t'=>$f['titulo'], 'd'=>$f['data']];
foreach ($pedidos as $p) $lista[] = ['t'=>$p['texto'], 'd'=>substr($p['criado'], 0, 10)];
$dm = function ($d) { return $d ? substr($d, 8, 2) . '/' . substr($d, 5, 2) : ''; };
$nomes = function ($on) use ($ONDE) { $r = []; foreach ($on as $o) if (isset($ONDE[$o])) $r[] = $ONDE[$o]; return implode(' + ', $r); };
$attr = function ($d, $s, $q, $on, $t) use ($e) { return 'class="c f" data-d="' . $e($d) . '" data-s="' . $e($s) . '" data-q="' . $e($q) . '" data-o="' . $e(implode(' ', $on)) . '" data-t="' . $e($t) . '"'; };
$opc = function ($arr) use ($e) { $h = ''; foreach ($arr as $k => $v) $h .= '<option value="' . $e($k) . '">' . $e($v) . '</option>'; return $h; };
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Sugestões · Odontomari</title>
<style>*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f6f6f7;color:#1d1d1f}header{background:#b8121b;color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}main{max-width:640px;margin:0 auto;padding:16px}h2{font-size:16px;margin:22px 0 10px}.c{background:#fff;border:1px solid #e4e4e7;border-radius:12px;padding:12px;margin-bottom:10px;font-size:14px;line-height:1.45}.c small{color:#6b6b70;display:block}textarea,select,input[type=date],input[type=search]{width:100%;border:1px solid #d4d4d8;border-radius:10px;padding:10px;font:inherit;margin:4px 0 10px;background:#fff}button{padding:10px 14px;border-radius:10px;border:1px solid #d4d4d8;background:#fff;font:inherit}button.sim{background:#1e7a3c;border-color:#1e7a3c;color:#fff;font-weight:700;width:100%}.ck label{margin-right:16px}.s{display:inline-block;border-radius:20px;padding:2px 10px;font-size:12px;font-weight:700;background:#eef4ff;color:#1b4b91}.aviso{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:10px;margin-bottom:10px;display:none}.msg{background:#e8f5ec;color:#1e7a3c;border-radius:10px;padding:12px;font-weight:600}.g{display:grid;grid-template-columns:1fr 1fr;gap:0 8px}</style><style><?= soc_nav_css() ?></style></head><body>
<header><h1>Sugestões de vídeos</h1></header>
<?= $protegida ? soc_nav('sugestoes') : '' ?><main>
<?php if (!$protegida): ?><div class="c">Página ainda sem senha.</div><?php else: ?>
<?php if (!empty($_GET['ok'])): ?><div class="msg"><?= $e($_GET['ok']) ?></div><?php endif; ?>
<h2>Tenho uma ideia</h2>
<form method="post" class="c" id="novo"><input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="acao" value="novo">
<button type="button" id="mic" style="width:100%;margin-bottom:8px">🎤 Falar a ideia</button>
<textarea name="texto" rows="4" maxlength="300" required placeholder="Toque no microfone ou escreva"></textarea>
<?php if ($chave !== ''): ?><button type="button" id="org" style="width:100%;margin-bottom:8px">✨ Organizar com IA</button><?php endif; ?>
<small id="st"></small>
<div class="aviso"></div>
<div class="ck">Onde vai: <?php foreach ($ONDE as $k => $v): ?><label><input type="checkbox" name="onde[]" value="<?= $k ?>" checked> <?= $v ?></label><?php endforeach; ?></div>
Quem faz<select name="quem"><?= $opc($QUEM) ?></select><button class="sim">Enviar sugestão</button></form>
<?php if ($novas): ?><h2>Ideias para você decidir (<?= count($novas) ?>)</h2><?php foreach ($novas as $i): ?>
<div class="c"><b><?= $e($i['tema']) ?></b><small><?= $i['tendencia'] ? 'Tendência · ' : '' ?><?= $e($QUEM[$i['de']] ?? $i['de']) ?> · <?= $dm($i['data']) ?> · <?= $e($nomes($i['onde'])) ?></small><?= $e($i['motivo']) ?><div class="aviso" data-tema="<?= $e($i['tema']) ?>"></div>
<form method="post"><input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="id" value="<?= $e($i['id']) ?>"><button name="acao" value="quero">✓ Quero</button> <button name="acao" value="agoranao">Agora não</button></form></div>
<?php endforeach; endif; ?>
<h2>Filtros</h2><div class="c g" id="filtros">
<label>Período<select id="fp"><option value="">Tudo</option><option value="0">Hoje</option><option value="7">Últimos 7 dias</option><option value="30">Últimos 30 dias</option><option value="x">Escolher datas</option></select></label>
<label>Situação<select id="fs"><option value="">Todas</option><?= $opc($SIT) ?></select></label>
<label>Quem<select id="fq"><option value="">Todos</option><?= $opc($QUEM) ?></select></label>
<label>Onde<select id="fo"><option value="">Todos</option><?= $opc($ONDE) ?></select></label>
<label class="dt">De<input type="date" id="fde"></label><label class="dt">Até<input type="date" id="fate"></label>
<label style="grid-column:1/-1">Buscar palavra<input type="search" id="fb"></label></div>
<h2>Pedidos</h2><?php if (!$pedidos): ?><div class="c">Nenhum pedido ainda.</div><?php endif; ?>
<?php foreach ($pedidos as $p): ?><div <?= $attr(substr($p['criado'], 0, 10), $p['sit'], $p['quem'], $p['onde'], $p['texto']) ?>>
<span class="s"><?= $SIT[$p['sit']] ?></span> <b><?= $e($p['texto']) ?></b><small><?= $dm(substr($p['criado'], 0, 10)) ?> · <?= $e($QUEM[$p['quem']] ?? $p['quem']) ?> · nº <?= $e($p['id']) ?></small>
<?php foreach ($p['onde'] as $o) echo $e($ONDE[$o] ?? $o) . (isset($p['dest'][$o]) ? ' ✓ publicado' : ' · falta') . '<br>'; ?>
<?= $p['obs'] ? '<small>' . $e($p['obs']) . '</small>' : '' ?><?php if (strpos($p['link'], 'https://') === 0): ?><a href="<?= $e($p['link']) ?>" target="_blank" rel="noopener">Assistir</a><?php endif; ?>
<?php if ($p['sit'] === 'esperando'): ?><form method="post"><input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="id" value="<?= $e($p['id']) ?>"><button name="acao" value="apagar">Apagar</button></form><?php endif; ?></div><?php endforeach; ?>
<h2>Já feito</h2><?php foreach ($feitos as $f): ?><div <?= $attr($f['data'], $f['sit'], $f['quem'], $f['onde'], $f['titulo']) ?>>
<span class="s"><?= $SIT[$f['sit']] ?></span> <?= $e($f['titulo']) ?><small><?= $dm($f['data']) ?> · <?= $e($QUEM[$f['quem']]) ?><?= $f['onde'] ? ' · ' . $e($nomes($f['onde'])) : '' ?></small><?php if (strpos($f['src'], 'https://') === 0): ?><a href="<?= $e($f['src']) ?>" target="_blank" rel="noopener">Assistir</a><?php endif; ?></div><?php endforeach; ?>
<?php endif; ?></main>
<script>
var L=<?= json_encode($lista, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, HOJE='<?= $hoje ?>';
function limpa(s){return s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase()}
var FORA='para como voce sabe dente dentes qual sobre mais pode antes depois quando porque essa esse seus suas dentista video'.split(' ');
function palavras(s){return limpa(s).split(/[^a-z0-9]+/).filter(function(w){return w.length>3&&FORA.indexOf(w)<0})}
var ultimo='',original='',iaPar=null;
function parecido(t,proprio){if(ultimo&&t===ultimo)return iaPar;var a=palavras(t).filter(function(w,i,x){return x.indexOf(w)===i}),r=null,min=Math.min(2,a.length);L.forEach(function(i){if(proprio&&i.t===t)return;var b=palavras(i.t);if(min&&a.filter(function(w){return b.some(function(x){return x.slice(0,6)===w.slice(0,6)})}).length>=min&&(!r||i.d>r.d))r=i});return r}
function frase(r){var n=Math.round((Date.parse(HOJE)-Date.parse(r.d))/864e5);return 'Tema parecido '+(n>0?'saiu há '+n+' dias':n<0?'já está marcado para daqui a '+(-n)+' dias':'é de hoje')+': “'+r.t+'”'}
function mostra(el,r){el.style.display=r?'block':'none';el.textContent=r?frase(r):''}
var F=document.getElementById('novo');
if(F){var ta=F.texto,av=F.querySelector('.aviso');ta.addEventListener('input',function(){mostra(av,parecido(ta.value))});
F.addEventListener('submit',function(ev){var r=parecido(ta.value);if(r&&!confirm(frase(r)+'\n\nQuer de novo?'))ev.preventDefault()})}
document.querySelectorAll('.aviso[data-tema]').forEach(function(el){mostra(el,parecido(el.dataset.tema,true))});
var IA=<?= $chave !== '' ? 'true' : 'false' ?>;
if(F){var mic=document.getElementById('mic'),org=document.getElementById('org'),st=document.getElementById('st'),SR=window.SpeechRecognition||window.webkitSpeechRecognition,rec=null,relogio=null,env=F.querySelector('.sim');
function espera(ms){clearTimeout(relogio);relogio=setTimeout(function(){if(rec)rec.stop()},ms)}
function ocupado(o){mic.disabled=env.disabled=o;if(org){org.disabled=o;org.textContent=o?'⏳ Organizando, aguarde…':'✨ Organizar com IA'}}
function organiza(){var fala=ta.value.trim();if(!IA||!fala)return;st.textContent='A IA está organizando. Leva alguns segundos.';ocupado(true);if(fala!==ultimo)original=fala;var rec150=L.slice().sort(function(a,b){return b.d.localeCompare(a.d)}).slice(0,150);var d=new FormData();d.append('lista',JSON.stringify(rec150.map(function(i){return i.t})));d.append('acao','interpretar');d.append('tok',F.tok.value);d.append('texto',fala);
fetch('sugestoes.php',{method:'POST',body:d,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.tema){st.textContent='A IA não respondeu ('+(j.erro||'')+'). O texto ficou como você falou.';return}
ta.value=(j.tema+(j.mostrar?'. '+j.mostrar:'')).slice(0,300).trim();ultimo=ta.value;iaPar=rec150[j.parecido-1]||null;if(j.onde.length)F.querySelectorAll('input[name="onde[]"]').forEach(function(c){c.checked=j.onde.indexOf(c.value)>=0});
st.textContent='Você falou: “'+original+'”. Confira, ajuste se quiser e toque em Enviar.';ta.dispatchEvent(new Event('input'))}).catch(function(){st.textContent='Sem conexão com a IA. O texto ficou como você falou.'}).then(function(){ocupado(false)})}
if(org)org.addEventListener('click',organiza);
if(!SR)mic.style.display='none';else mic.addEventListener('click',function(){if(rec){rec.stop();return}
var antes='';rec=new SR();rec.lang='pt-BR';rec.continuous=true;rec.interimResults=true;
rec.onresult=function(ev){var t='';for(var i=0;i<ev.results.length;i++)t+=ev.results[i][0].transcript;antes=t;ta.value=t.slice(0,300);espera(5000)};
rec.onerror=function(){st.textContent='Não consegui ouvir. Libere o microfone ou escreva.'};
rec.onend=function(){clearTimeout(relogio);rec=null;mic.textContent='🎤 Falar a ideia';if(antes){ta.value=antes.slice(0,1000);organiza();if(!IA)ta.dispatchEvent(new Event('input'))}};
rec.start();espera(8000);mic.textContent='⏹ Terminei de falar';st.textContent='Ouvindo… quando você parar de falar, termina sozinho.'})}
function v(i){var x=document.getElementById(i);return x?x.value:''}
function filtra(){var p=v('fp'),de='',ate='';document.querySelectorAll('.dt').forEach(function(x){x.style.display=p==='x'?'':'none'});
if(p==='x'){de=v('fde');ate=v('fate')}else if(p!==''){de=new Date(Date.parse(HOJE)-(+p)*864e5).toISOString().slice(0,10);ate=HOJE}
document.querySelectorAll('.f').forEach(function(c){var d=c.dataset,ok=(!de||d.d>=de)&&(!ate||d.d<=ate)&&(!v('fs')||d.s===v('fs'))&&(!v('fq')||d.q===v('fq'))&&(!v('fo')||d.o.split(' ').indexOf(v('fo'))>=0)&&(!v('fb')||limpa(d.t).indexOf(limpa(v('fb')))>=0);c.style.display=ok?'':'none'})}
var G=document.getElementById('filtros');if(G){G.addEventListener('input',filtra);filtra()}
</script></body></html>
