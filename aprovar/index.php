<?php
/* Página de aprovação da TV — Odontomari
   Fica em tv.odontomari.com.br/aprovar (pasta protegida por senha no cPanel: "Privacidade de diretórios").
   Lê o que está aguardando no conteudo.json do GitHub e grava as decisões em ../aprovacoes.json,
   que a TV consulta a cada 5 minutos. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
session_start();

// Segurança: só funciona com a senha do cPanel ativa nesta pasta.
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';

const CONTEUDO = 'https://raw.githubusercontent.com/odontomaridigital-droid/odontomari-tv/main/conteudo.json';
$arqAprov = __DIR__ . '/../aprovacoes.json';
require __DIR__ . '/_social.php'; require __DIR__ . '/_par.php';

// Cards de saúde que já existiam na TV antes (estão dentro da página da TV)
$FIXOS = [
  'card-escovacao'  => ['tag'=>'Dica de saúde','titulo'=>'Escove os dentes por 2 minutos, 3 vezes ao dia','texto'=>'Use creme dental com flúor e não esqueça a língua. Escovar com calma vale mais do que escovar com força.'],
  'card-fio-dental' => ['tag'=>'Você sabia?','titulo'=>'O fio dental limpa onde a escova não alcança','texto'=>'Passe o fio todos os dias, de preferência antes de dormir, para proteger as gengivas e evitar cáries entre os dentes.'],
  'card-gengiva'    => ['tag'=>'Atenção','titulo'=>'Gengiva sangrando ao escovar?','texto'=>'Sangramento é um sinal de alerta. Converse com nossa equipe para uma avaliação.'],
  'card-6-meses'    => ['tag'=>'Prevenção','titulo'=>'Visite o dentista pelo menos a cada 6 meses','texto'=>'Consultas regulares encontram problemas cedo, quando o tratamento é mais simples.'],
];

function baixa($url) {
  $ctx = stream_context_create(['http'=>['timeout'=>10,'header'=>"User-Agent: odontomari-tv\r\n"]]);
  $t = @file_get_contents($url . '?t=' . time(), false, $ctx);
  if ($t === false && function_exists('curl_init')) {
    $c = curl_init($url . '?t=' . time());
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_USERAGENT=>'odontomari-tv']);
    $t = curl_exec($c); curl_close($c);
  }
  return $t ?: '';
}
function le_aprov($arq) {
  $j = is_file($arq) ? json_decode(file_get_contents($arq), true) : null;
  if (!is_array($j)) $j = [];
  return ['aprovados'=>array_values($j['aprovados'] ?? []), 'recusados'=>array_values($j['recusados'] ?? []), 'historico'=>$j['historico'] ?? []];
}
function grava_aprov($arq, $id, $acao, $quem, $motivo = '', $junto = '') {
  $f = fopen($arq, 'c+'); if (!$f) return false;
  flock($f, LOCK_EX);
  $j = json_decode(stream_get_contents($f), true); if (!is_array($j)) $j = [];
  $a = array_values(array_diff($j['aprovados'] ?? [], [$id]));
  $r = array_values(array_diff($j['recusados'] ?? [], [$id]));
  if ($acao === 'aprovar') $a[] = $id;
  if ($acao === 'recusar') $r[] = $id;
  $h = $j['historico'] ?? [];
  $reg = ['id'=>$id, 'acao'=>$acao, 'quando'=>date('c')];
  if ($acao === 'recusar' && $motivo !== '') $reg['motivo'] = $motivo;   // o robô lê este motivo para corrigir e refazer
  if ($junto !== '') $reg['junto_com'] = $junto;   // decidida junto com a outra versão do mesmo vídeo (redes/TV)
  soc_reg_gravar($reg + ['quem'=>$quem], $h);
  array_unshift($h, $reg);
  $novo = ['aprovados'=>$a, 'recusados'=>$r, 'historico'=>array_slice($h, 0, 200)];
  ftruncate($f, 0); rewind($f);
  fwrite($f, json_encode($novo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  fflush($f); flock($f, LOCK_UN); fclose($f);
  return true;
}
$e = function($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

if (empty($_SESSION['tok'])) $_SESSION['tok'] = bin2hex(random_bytes(16));
$msg = '';
if ($protegida && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = preg_replace('/[^A-Za-z0-9._:%\/-]/', '', $_POST['id'] ?? '');
  $acao = $_POST['acao'] ?? '';
  if (hash_equals($_SESSION['tok'], $_POST['tok'] ?? '') && $id !== '' && in_array($acao, ['aprovar','recusar','desfazer'], true)) {
    $motivo = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['motivo'] ?? ''))), 0, 300, 'UTF-8');
    if ($acao === 'recusar' && $motivo === '') {
      header('Location: ./?ok=' . urlencode('Não recusei ainda: escreva o motivo da recusa no campo e toque em Recusar de novo. Assim o robô e o Muse sabem o que corrigir.') . '#i-' . rawurlencode($id)); exit;
    }
    $cont = ($acao === 'desfazer') ? [] : (json_decode(baixa(CONTEUDO), true) ?: []);
    $extra = ''; $outro = par_outro($id, $acao, le_aprov($arqAprov));
    foreach (array_merge([$id], $outro) as $alvo) { if ($acao === 'aprovar') $extra .= soc_aprovar($alvo, $cont);
    if ($acao === 'recusar') soc_recusar($alvo, $motivo, $cont);
    if ($acao === 'desfazer') soc_desfazer($alvo);
    grava_aprov($arqAprov, $alvo, $acao, $usuario, $motivo, $alvo === $id ? '' : $id); } if ($outro && $acao !== 'aprovar') $extra = ' Vale para as redes e para a TV.';
    $msg = ['aprovar'=>'Aprovado. Aparece na TV em até 5 minutos.', 'recusar'=>'Recusado. O motivo foi guardado para o robô e o Muse corrigirem.', 'desfazer'=>'Decisão desfeita. Voltou para a fila.'][$acao] . $extra;
  }
  header('Location: ./?ok=' . urlencode($msg)); exit;
}
$msg = $_GET['ok'] ?? '';

// Monta a lista
$conteudo = json_decode(baixa(CONTEUDO), true) ?: [];
$aprov = le_aprov($arqAprov);
$decididos = array_merge($aprov['aprovados'], $aprov['recusados']);
$hoje = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$itens = [];
foreach ($conteudo['aguardando_aprovacao'] ?? [] as $it) {
  if (empty($it['id'])) continue;
  if (!empty($it['ate']) && $it['ate'] < $hoje) continue;
  $tipo = 'card'; $src = '';
  $s = $it['src'] ?? '';
  if (strpos($s, 'https://cdn.jsdelivr.net/gh/odontomaridigital-droid/odontomari-tv@') === 0) {
    if (($it['tipo'] ?? '') === 'video') { $tipo = 'video'; $src = $s; }
    elseif (($it['tipo'] ?? '') === 'imagem') { $tipo = 'imagem'; $src = $s; }
  }
  $origem = (($it['origem'] ?? '') === 'clinica') ? 'Peça da clínica' : 'Robô';
  $itens[] = ['id'=>$it['id'], 'tipo'=>$tipo, 'src'=>$src, 'tag'=>$it['tag'] ?? '', 'titulo'=>$it['titulo'] ?? '', 'texto'=>$it['texto'] ?? '', 'origem'=>$origem,
             'legenda'=>trim((string)($it['legenda'] ?? '')), 'social'=>is_array($it['social'] ?? null) ? $it['social'] : null];
}
foreach ($conteudo['pendentes_fixos_saude'] ?? [] as $id) {
  if (isset($FIXOS[$id])) $itens[] = ['id'=>$id, 'tipo'=>'card', 'origem'=>'Card antigo da TV'] + $FIXOS[$id];
  elseif (strpos($id, 'imagens/') === 0) $itens[] = ['id'=>$id, 'tipo'=>'imagem', 'src'=>'../' . $id, 'origem'=>'Imagem da pasta "imagens"'];
}
foreach (soc_videos_pasta() as $v) $itens[] = $v;
foreach (soc_itens_muse() as $m) { if (preg_match('/^midia\.php\?d=(entrada|publicar)&n=([a-z0-9-]+)$/', $m['src'], $x)) $m['src'] .= '&v=' . (int)@filemtime(soc_raiz() . ($x[1] === 'entrada' ? '/entrada/' : '/publicar/vertical/') . $x[2] . '.mp4'); $itens[] = $m; }
$pend = array_values(array_filter($itens, function($i) use ($decididos) { return !in_array($i['id'], $decididos, true); }));
$feitos = array_values(array_filter($itens, function($i) use ($decididos) { return in_array($i['id'], $decididos, true); }));
$pend = par_juntar($pend); $feitos = par_juntar($feitos, $aprov['aprovados']); // Ordem: quem publica primeiro fica em cima. Sem data (só TV) vai depois, do mais antigo para o mais novo.
$inicio = [];
foreach ($conteudo['aguardando_aprovacao'] ?? [] as $it) if (!empty($it['id']) && !empty($it['de'])) $inicio[$it['id']] = substr($it['de'], 0, 10);
foreach ($pend as $k => $i) {
  $nome = strpos($i['id'], 'muse:') === 0 ? substr($i['id'], 5) : (string)($i['social']['nome'] ?? '');
  $pub = preg_match('/^\d{4}-\d{2}-\d{2}/', $nome, $m) ? $m[0] : ($inicio[$i['id']] ?? '');
  $criado = preg_match('/\d{4}-\d{2}-\d{2}/', $i['id'], $m) ? $m[0] : '';
  $redes = strpos($i['id'], 'muse:') === 0 ? empty($i['tv']) : !empty($i['social']);
  if ($pub === '') $rotulo = $redes ? 'Sem data marcada' : 'Só TV · entra assim que aprovar';
  else {
    $dm = substr($pub, 8, 2) . '/' . substr($pub, 5, 2);
    if ($pub < $hoje) $rotulo = 'Atrasado · era para ' . $dm;
    else $rotulo = ($redes ? 'Publica ' : 'Entra na TV ') . ($pub === $hoje ? 'hoje' : 'em ' . $dm);
  }
  $pend[$k]['rotulo'] = $rotulo;
  $pend[$k]['atraso'] = $pub !== '' && $pub < $hoje;
  $pend[$k]['ordem'] = $pub !== '' ? '0' . $pub : '1' . $criado;
}
usort($pend, function ($a, $b) { return strcmp($a['ordem'], $b['ordem']); });
// Já decididos: a decisão mais recente primeiro.
$quando = []; $quem = [];
foreach (soc_reg_ler($aprov['historico']) as $h) if (!empty($h['id']) && !isset($quando[$h['id']])) { $quando[$h['id']] = (string)($h['quando'] ?? ''); $quem[$h['id']] = (string)($h['quem'] ?? ''); }
usort($feitos, function ($a, $b) use ($quando) { return strcmp($quando[$b['id']] ?? '', $quando[$a['id']] ?? ''); });
$dia = function ($id) use ($quando, $quem) {
  $d = soc_data_hora($quando[$id] ?? '');
  return ($d === '' ? 'Sem data registrada' : 'em ' . $d) . (!empty($quem[$id]) ? ' · usuário ' . $quem[$id] : '');
};
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Aprovação da TV · Odontomari</title>
<style>
:root{--red:#b8121b;--ink:#1d1d1f;--mute:#6b6b70;--bg:#f6f6f7;--line:#e4e4e7;--ok:#1e7a3c}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
header{background:var(--red);color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}header p{margin:4px 0 0;opacity:.9;font-size:14px}
main{max-width:640px;margin:0 auto;padding:16px}
.msg{background:#e8f5ec;color:var(--ok);border-radius:10px;padding:12px 14px;margin-bottom:14px;font-weight:600;position:sticky;top:56px;z-index:5;box-shadow:0 2px 8px rgba(0,0,0,.15)}.msg.alerta{background:#fff4e5;color:#8a4b00;border:2px solid #e0a000}
.aviso{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:14px;line-height:1.5}
h2{font-size:16px;margin:22px 0 10px}
.quando{padding:9px 14px;font-weight:700;font-size:14px;background:#eef4ff;color:#1b4b91}.quando.atraso{background:#fff4e5;color:#8a4b00}
.item{background:#fff;border:1px solid var(--line);border-radius:14px;overflow:hidden;margin-bottom:14px}
.prev{display:grid;grid-template-columns:1fr 30%;min-height:150px}
.prev .t{padding:14px}.prev .a{background:var(--red)}
.tag{display:inline-block;background:var(--red);color:#fff;font-size:12px;font-weight:700;padding:3px 10px;border-radius:20px}
.prev h3{margin:8px 0 6px;font-size:18px;line-height:1.2}.prev p{margin:0;color:var(--mute);font-size:14px;line-height:1.4}
.img{display:block;width:100%;height:auto;background:#000}
.cap{padding:12px 14px 0}.cap h3{margin:8px 0 6px;font-size:18px;line-height:1.2}.cap p{margin:0;color:var(--mute);font-size:14px;line-height:1.4}
.orig{font-size:12px;color:var(--mute);padding:8px 14px 0}
.bt{display:block;padding:12px 14px 14px}.bt textarea{width:100%;border:1px solid var(--line);border-radius:10px;padding:10px;font:inherit;font-size:14px;margin-bottom:10px;resize:vertical}.dois{display:flex;gap:10px}.mic{display:block;width:100%;margin:-2px 0 10px;padding:10px;border:1px solid var(--line);border-radius:10px;background:#fff;font:inherit;font-size:14px}.mic.ouvindo{background:#fde8e8;border-color:#c0392b;color:#c0392b;font-weight:700}textarea.falta{border:2px solid #c0392b!important;background:#fff6f6}.dois button{flex:1}.leg{margin:10px 14px 0;padding:10px 12px;background:#f6f6f7;border-radius:10px;font-size:13px;line-height:1.45;color:#333}
.bt button{width:100%;padding:13px;border-radius:10px;font-size:16px;font-weight:700;border:1px solid var(--line);background:#fff;color:var(--ink)}
.bt .sim{background:var(--ok);color:#fff;border-color:var(--ok)}
.vazio{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;text-align:center;color:var(--mute)}
.feito{display:flex;justify-content:space-between;align-items:center;gap:10px;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin-bottom:8px;font-size:14px}
.feito .dh{display:block;color:var(--mute);margin-top:3px}.feito b.s{color:var(--ok)}.feito b.n{color:var(--red)}.feito button{padding:8px 10px;border-radius:8px;border:1px solid var(--line);background:#fff}
</style><style><?= soc_nav_css() ?></style></head><body>
<header><h1>Aprovação da TV</h1><p>Odontomari · conteúdo de saúde para a sala de espera</p></header>
<?= $protegida ? soc_nav('videos') : '' ?>
<main>
<?php if (!$protegida): ?>
  <div class="aviso"><b>Página ainda sem senha.</b> Por segurança ela só funciona depois que a pasta <b>tv/aprovar</b> for protegida no cPanel, em "Privacidade de diretórios".</div>
<?php else: ?>
  <?php if ($msg): ?><div class="msg<?= strpos($msg, 'Não recusei') === 0 ? ' alerta' : '' ?>"><?= $e($msg) ?></div><?php endif; ?>
  <h2><?= count($pend) ?> aguardando sua aprovação</h2>
  <?php if (!$pend): ?><div class="vazio">Nada para aprovar agora.</div><?php endif; ?>
  <?php foreach ($pend as $i): ?>
    <div class="item" id="<?= $e('i-' . $i['id']) ?>">
      <div class="quando<?= $i['atraso'] ? ' atraso' : '' ?>"><?= $e($i['rotulo']) ?></div>
      <?php if ($i['tipo'] === 'video'): ?>
        <video class="img" src="<?= $e($i['src']) ?>" controls playsinline preload="none"></video>
        <div class="cap"><span class="tag"><?= $e($i['tag']) ?></span><h3><?= $e($i['titulo']) ?></h3><?php if ($i['texto'] !== ''): ?><p><?= $e($i['texto']) ?></p><?php endif; ?></div>
      <?php elseif ($i['tipo'] === 'imagem'): ?>
        <img class="img" src="<?= $e($i['src']) ?>" alt="">
        <?php if (!empty($i['titulo'])): ?><div class="cap"><span class="tag"><?= $e($i['tag']) ?></span><h3><?= $e($i['titulo']) ?></h3><?php if ($i['texto'] !== ''): ?><p><?= $e($i['texto']) ?></p><?php endif; ?></div><?php endif; ?>
      <?php else: ?>
        <div class="prev"><div class="t"><span class="tag"><?= $e($i['tag']) ?></span><h3><?= $e($i['titulo']) ?></h3><p><?= $e($i['texto']) ?></p></div><div class="a"></div></div>
      <?php endif; ?>
      <?php if (!empty($i['legenda'])): ?><div class="leg"><b><?= !empty($i['tv']) ? 'Descrição interna (não aparece na tela da TV):' : 'Legenda que vai para o Instagram e o TikTok:' ?></b><br><?= nl2br($e($i['legenda'])) ?></div><?php endif; ?>
      <?php if (!empty($i['src_tv'])): ?><div class="leg"><a href="<?= $e($i['src_tv']) ?>" target="_blank">Ver versão da TV</a></div><?php endif; ?><div class="orig"><?= $e($i['origem']) ?><?= !empty($i['social']) ? ' · também vai para as redes' : '' ?></div>
      <form method="post" class="bt">
        <input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="id" value="<?= $e($i['id']) ?>">
        <textarea name="motivo" rows="2" maxlength="300" placeholder="Motivo da recusa (obrigatório para recusar; o robô e o Muse leem e corrigem)"></textarea>
        <button type="button" class="mic" hidden>🎤 Falar o motivo</button>
        <div class="dois"><button name="acao" value="recusar">✕ Recusar</button><button name="acao" value="aprovar" class="sim">✓ Aprovar</button></div>
      </form>
    </div>
  <?php endforeach; ?>
  <?php if ($feitos): ?>
    <h2>Já decididos</h2><p class="orig" style="padding:0 0 8px">A lista completa, com data e hora, está em <a href="historico.php">Histórico</a>.</p>
    <?php foreach ($feitos as $i): $ok = in_array($i['id'], $aprov['aprovados'], true); ?>
      <div class="feito"><span><?= $ok ? '<b class="s">Aprovado</b>' : '<b class="n">Recusado</b>' ?> · <?= $e(($i['tipo'] === 'imagem' && empty($i['titulo'])) ? basename($i['id']) : $i['titulo']) ?><small class="dh"><?= $e($dia($i['id'])) ?></small></span>
        <form method="post"><input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="id" value="<?= $e($i['id']) ?>"><input type="hidden" name="acao" value="desfazer"><button>Desfazer</button></form></div>
    <?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>
<script>
document.querySelectorAll('form.bt').forEach(function(f){
  var ta=f.querySelector('textarea[name=motivo]'), mic=f.querySelector('.mic');
  f.addEventListener('submit',function(ev){
    var b=ev.submitter;
    if(b && b.value==='recusar' && !ta.value.trim()){
      ev.preventDefault(); ta.classList.add('falta');
      ta.placeholder='Escreva ou fale o motivo aqui e toque em Recusar de novo';
      ta.scrollIntoView({block:'center'}); ta.focus();
    }
  });
  ta.addEventListener('input',function(){ta.classList.remove('falta');});
  var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
  if(SR && mic){
    mic.hidden=false; var rec=null;
    mic.addEventListener('click',function(){
      if(rec){rec.stop();return;}
      rec=new SR(); rec.lang='pt-BR'; rec.interimResults=false; rec.continuous=false;
      mic.classList.add('ouvindo'); mic.textContent='🎤 Ouvindo… toque para parar';
      rec.onresult=function(e){var t='';for(var i=e.resultIndex;i<e.results.length;i++)t+=e.results[i][0].transcript;
        ta.value=(ta.value?ta.value+' ':'')+t.trim(); ta.value=ta.value.slice(0,300); ta.classList.remove('falta');};
      rec.onend=rec.onerror=function(){rec=null;mic.classList.remove('ouvindo');mic.textContent='🎤 Falar o motivo';};
      try{rec.start();}catch(x){rec=null;mic.classList.remove('ouvindo');mic.textContent='🎤 Falar o motivo';}
    });
  }
});
</script>
</main></body></html>
