<?php
/* Gera a chave que o Muse usa na API (https://odontomari.com.br/api-social/). Só abre com a senha da pasta.
   A chave aparece UMA vez, nesta tela. O servidor guarda só uma "impressão digital" dela (fora das pastas do site).
   Gerar de novo troca a chave: a anterior deixa de funcionar na hora. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
session_start();
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';
$arq = dirname(__DIR__, 2) . '/social-chave.json';
if (empty($_SESSION['tok'])) $_SESSION['tok'] = bin2hex(random_bytes(16));

$chave = ''; $erro = '';
if ($protegida && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['tok'], $_POST['tok'] ?? '')) { $erro = 'Sessão expirada. Recarregue a página.'; }
  else {
    $chave = 'odm_' . bin2hex(random_bytes(24));
    $ok = file_put_contents($arq, json_encode(['hash' => hash('sha256', $chave), 'criada_em' => date('c'), 'por' => $usuario]), LOCK_EX);
    if ($ok === false) { $chave = ''; $erro = 'Não consegui gravar a chave no servidor.'; } else { @chmod($arq, 0600); }
  }
}
$existe = is_file($arq);
$quando = $existe ? (json_decode((string)file_get_contents($arq), true)['criada_em'] ?? '') : '';
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Chave do Muse · Odontomari</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f6f6f7;color:#1d1d1f}
header{background:#b8121b;color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}
main{max-width:640px;margin:0 auto;padding:16px;line-height:1.5}
.box{background:#fff;border:1px solid #e4e4e7;border-radius:14px;padding:16px;margin-bottom:14px}
.chave{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:15px;word-break:break-all;background:#fff4e5;border-radius:10px;padding:14px;user-select:all}
button{padding:13px 16px;border-radius:10px;font-size:16px;font-weight:700;border:0;background:#b8121b;color:#fff;width:100%}
.aviso{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:14px}
</style></head><body>
<header><h1>Chave do Muse</h1></header><main>
<?php if (!$protegida): ?>
  <div class="aviso"><b>Página sem senha.</b> Só funciona depois que a pasta tv/aprovar for protegida no cPanel.</div>
<?php else: ?>
  <?php if ($erro): ?><div class="aviso"><?= $e($erro) ?></div><?php endif; ?>
  <?php if ($chave): ?>
    <div class="box"><b>Sua chave nova (aparece só agora):</b><p class="chave"><?= $e($chave) ?></p>
    <p>Copie e cole <b>somente</b> no link seguro que o Muse gerar para a chave. Não mande por conversa, e-mail ou mensagem. Ao sair desta página ela não aparece mais.</p></div>
  <?php else: ?>
    <div class="box">
      <p><?= $existe ? 'Já existe uma chave' . ($quando ? ' (criada em ' . $e(date('d/m/Y H:i', strtotime($quando))) . ')' : '') . '. Gerar outra <b>cancela a anterior</b> na hora; depois é preciso colocar a nova no Muse.' : 'Ainda não existe chave. Gere uma para liberar o Muse.' ?></p>
      <form method="post"><input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><button><?= $existe ? 'Gerar uma nova chave' : 'Gerar a chave' ?></button></form>
    </div>
  <?php endif; ?>
<?php endif; ?>
</main></body></html>
