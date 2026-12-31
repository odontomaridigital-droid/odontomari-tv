<?php
/* Comentários das redes: o Muse lê os comentários e sugere uma resposta; aqui a Dra. ou o Fernando aprovam, editam ou recusam.
   Só o que for aprovado volta para o Muse publicar (servidor/api-social/respostas.php). Nada é respondido sozinho. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
session_start();
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';
require __DIR__ . '/_social.php';
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

function com_raiz() { return soc_raiz() . '/comentarios'; }
function com_dirs_pg() { foreach (['', '/pendentes', '/aprovados', '/recusados', '/enviados'] as $d) if (!is_dir(com_raiz() . $d)) @mkdir(com_raiz() . $d, 0755, true); }
function com_ler($f) { $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null; return is_array($j) ? $j : []; }
function com_lista($dir) {
  $r = [];
  foreach (glob(com_raiz() . "/$dir/*.json") ?: [] as $f) { $c = com_ler($f); if (!empty($c['id'])) { $c['_chave'] = basename($f, '.json'); $r[] = $c; } }
  usort($r, function ($a, $b) { return strcmp($a['recebido_em'] ?? '', $b['recebido_em'] ?? ''); });
  return $r;
}
/* Avisos para quem aprova: dado pessoal ou promessa clínica na resposta. */
function com_avisos($txt) {
  $a = [];
  if (preg_match('/\d[\d\s().-]{7,}\d/', $txt)) $a[] = 'A resposta tem um número (telefone?). Confira se é o do consultório.';
  if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/', $txt)) $a[] = 'A resposta tem um e-mail.';
  if (preg_match('/\b(garant|cura|100 ?%|sem dor|resultado certo)/iu', $txt)) $a[] = 'Cuidado: a resposta parece prometer resultado. Isso não é permitido na publicidade odontológica.';
  return $a;
}

if (empty($_SESSION['tok'])) $_SESSION['tok'] = bin2hex(random_bytes(16));
$msg = '';
if ($protegida && $_SERVER['REQUEST_METHOD'] === 'POST') {
  com_dirs_pg();
  $ch = preg_replace('/[^A-Za-z0-9_.-]/', '', $_POST['ch'] ?? '');
  $acao = $_POST['acao'] ?? '';
  if (hash_equals($_SESSION['tok'], $_POST['tok'] ?? '') && $ch !== '' && $ch[0] !== '.' && in_array($acao, ['aprovar', 'recusar', 'desfazer'], true)) {
    if ($acao === 'desfazer') {
      $o = com_raiz() . "/aprovados/$ch.json";
      if (is_file($o)) { rename($o, com_raiz() . "/pendentes/$ch.json"); $msg = 'Desfeito. Voltou para a fila de comentários.'; }
      else $msg = 'Não deu para desfazer: essa resposta já foi publicada pelo Muse.';
    } else {
      $o = com_raiz() . "/pendentes/$ch.json";
      $c = com_ler($o);
      if (!$c) { $msg = 'Esse comentário já foi decidido.'; }
      elseif ($acao === 'aprovar') {
        $r = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['resposta'] ?? ''))), 0, 300, 'UTF-8');
        if ($r === '') { header('Location: comentarios.php?ok=' . urlencode('Não aprovei ainda: escreva a resposta no campo e toque em Aprovar de novo.') . '#c-' . rawurlencode($ch)); exit; }
        $c['resposta_final'] = $r; $c['decidido_em'] = date('c'); $c['decidido_por'] = $usuario; $c['editada'] = ($r !== ($c['resposta_sugerida'] ?? ''));
        file_put_contents(com_raiz() . "/aprovados/$ch.json", json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        unlink($o);
        $msg = 'Resposta aprovada. O Muse publica na próxima checagem.';
      } else {
        $m = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['motivo'] ?? ''))), 0, 300, 'UTF-8');
        $c['motivo'] = $m; $c['decidido_em'] = date('c'); $c['decidido_por'] = $usuario;
        file_put_contents(com_raiz() . "/recusados/$ch.json", json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        unlink($o);
        $msg = 'Ok, esse comentário não será respondido.';
      }
    }
  }
  header('Location: comentarios.php?ok=' . urlencode($msg)); exit;
}
$msg = $_GET['ok'] ?? '';
if ($protegida) { com_dirs_pg(); $pend = com_lista('pendentes'); $apr = com_lista('aprovados'); $env = array_slice(array_reverse(com_lista('enviados')), 0, 10); }
$CAT = ['agendamento' => 'Quer agendar', 'duvida_saude' => 'Dúvida de saúde', 'elogio' => 'Elogio', 'reclamacao' => 'Reclamação', 'outro' => 'Outro'];
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Comentários · Odontomari</title>
<style>
:root{--red:#b8121b;--ink:#1d1d1f;--mute:#6b6b70;--bg:#f6f6f7;--line:#e4e4e7;--ok:#1e7a3c}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
header{background:var(--red);color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}header p{margin:4px 0 0;opacity:.9;font-size:14px}
main{max-width:640px;margin:0 auto;padding:16px}h2{font-size:16px;margin:22px 0 10px}
.msg{background:#e8f5ec;color:var(--ok);border-radius:10px;padding:12px 14px;margin-bottom:14px;font-weight:600;position:sticky;top:56px;z-index:5;box-shadow:0 2px 8px rgba(0,0,0,.15)}.msg.alerta{background:#fff4e5;color:#8a4b00;border:2px solid #e0a000}
.aviso{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:12px 14px;line-height:1.5;margin:10px 14px 0;font-size:14px}
.item{background:#fff;border:1px solid var(--line);border-radius:14px;overflow:hidden;margin-bottom:14px}
.top{padding:12px 14px 0;display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.tag{display:inline-block;font-size:12px;font-weight:700;padding:3px 10px;border-radius:20px;background:#eee;color:#333}
.tag.agendamento{background:#e3f1ff;color:#0a4d8c}.tag.duvida_saude{background:#ffe9e9;color:#a01010}.tag.elogio{background:#e8f5ec;color:var(--ok)}.tag.reclamacao{background:#fff4e5;color:#8a4b00}
.quem{font-size:13px;color:var(--mute)}
.com{margin:10px 14px 0;padding:10px 12px;background:#f6f6f7;border-radius:10px;font-size:15px;line-height:1.45}
.dica{margin:10px 14px 0;font-size:13px;color:#a01010}
form.bt{display:block;padding:12px 14px 14px}form.bt label{font-size:13px;color:var(--mute)}
form.bt textarea{width:100%;border:1px solid var(--line);border-radius:10px;padding:10px;font:inherit;font-size:15px;margin:4px 0 4px;resize:vertical}
.cont{font-size:12px;color:var(--mute);text-align:right;margin-bottom:8px}
.dois{display:flex;gap:10px}.dois button{flex:1;padding:13px;border-radius:10px;font-size:16px;font-weight:700;border:1px solid var(--line);background:#fff;color:var(--ink)}.dois .sim{background:var(--ok);color:#fff;border-color:var(--ok)}
.vazio{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;text-align:center;color:var(--mute)}
.feito{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin-bottom:8px;font-size:14px}
.feito small{display:block;color:var(--mute);margin-top:2px}.feito button{padding:8px 10px;border-radius:8px;border:1px solid var(--line);background:#fff}
.sem{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:14px;line-height:1.5}
<?= soc_nav_css() ?>
</style></head><body>
<header><h1>Comentários</h1><p>Respostas sugeridas pelo Muse · nada é publicado sem a sua aprovação</p></header>
<?= $protegida ? soc_nav('comentarios') : '' ?>
<main>
<?php if (!$protegida): ?>
  <div class="sem"><b>Página ainda sem senha.</b> Ela só funciona com a pasta protegida no cPanel.</div>
<?php else: ?>
  <?php if ($msg): ?><div class="msg<?= strpos($msg, 'Não ') === 0 ? ' alerta' : '' ?>"><?= $e($msg) ?></div><?php endif; ?>
  <h2><?= count($pend) ?> comentário(s) aguardando</h2>
  <?php if (!$pend): ?><div class="vazio">Nenhum comentário para decidir agora.</div><?php endif; ?>
  <?php foreach ($pend as $c): $cat = $c['categoria'] ?? 'outro'; $av = com_avisos($c['resposta_sugerida'] ?? ''); ?>
    <div class="item" id="<?= $e('c-' . $c['_chave']) ?>">
      <div class="top"><span class="tag <?= $e($cat) ?>"><?= $e($CAT[$cat] ?? 'Outro') ?></span>
        <span class="quem"><?= $e(soc_plat($c['plataforma'])) ?> · <?= $e($c['autor'] ?: 'sem nome') ?><?= !empty($c['post']) ? ' · post ' . $e($c['post']) : '' ?></span></div>
      <div class="com"><?= nl2br($e($c['texto'])) ?></div>
      <?php if ($cat === 'duvida_saude'): ?><div class="dica">Dúvida de saúde: a resposta não deve dar diagnóstico nem orientação de tratamento. O certo é convidar para avaliação no consultório.</div><?php endif; ?>
      <?php foreach ($av as $x): ?><div class="aviso"><?= $e($x) ?></div><?php endforeach; ?>
      <form method="post" class="bt">
        <input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="ch" value="<?= $e($c['_chave']) ?>">
        <label>Resposta que será publicada (você pode editar):</label>
        <textarea name="resposta" rows="3" maxlength="300"><?= $e($c['resposta_sugerida'] ?? '') ?></textarea>
        <div class="cont"><?= $c['plataforma'] === 'tiktok' ? 'No TikTok, respostas curtas funcionam melhor (limite da plataforma).' : '' ?></div>
        <div class="dois"><button name="acao" value="recusar" formnovalidate>Não responder</button><button name="acao" value="aprovar" class="sim">✓ Aprovar resposta</button></div>
      </form>
    </div>
  <?php endforeach; ?>
  <?php if ($apr): ?><h2>Aprovadas, esperando o Muse publicar</h2>
    <?php foreach ($apr as $c): ?><div class="feito"><span><?= $e($c['resposta_final'] ?? '') ?><small><?= $e(soc_plat($c['plataforma'])) ?> · <?= $e($c['autor'] ?? '') ?><?= !empty($c['erro']) ? ' · falhou: ' . $e($c['erro']) : '' ?></small></span>
      <form method="post"><input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="ch" value="<?= $e($c['_chave']) ?>"><input type="hidden" name="acao" value="desfazer"><button>Desfazer</button></form></div><?php endforeach; ?>
  <?php endif; ?>
  <?php if ($env): ?><h2>Últimas respostas já publicadas</h2>
    <?php foreach ($env as $c): ?><div class="feito"><span><?= $e($c['resposta_final'] ?? '') ?><small><?= $e(soc_plat($c['plataforma'])) ?> · <?= $e($c['autor'] ?? '') ?> · <?= $e(substr($c['enviado_em'] ?? '', 0, 10)) ?></small></span></div><?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>
</main></body></html>
