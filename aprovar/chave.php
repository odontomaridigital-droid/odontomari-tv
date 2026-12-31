<?php
/* Gera as chaves da API (https://odontomari.com.br/api-social/): uma do Muse e outra dos agentes do computador.
   Só abre com a senha da pasta. A chave aparece UMA vez, nesta tela. O servidor guarda só uma "impressão digital" dela
   (fora das pastas do site). Gerar de novo troca só aquela chave: a anterior dela deixa de funcionar na hora. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
session_start();
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
$protegida = $usuario !== '';
$raiz = dirname(__DIR__, 2);
$quem = [
  'muse'    => ['nome' => 'Muse', 'arq' => $raiz . '/social-chave.json', 'onde' => 'Copie e cole <b>somente</b> no link seguro que o Muse gerar para a chave.'],
  'agentes' => ['nome' => 'Agentes do computador', 'arq' => $raiz . '/social-chave-agentes.json', 'onde' => 'Copie e salve <b>somente</b> no arquivo <b>odontomari-chave.txt</b>, na sua pasta de usuário do computador (C:\Users\Avell).'],
];
if (empty($_SESSION['tok'])) $_SESSION['tok'] = bin2hex(random_bytes(16));

$chave = ''; $erro = ''; $nova = '';
if ($protegida && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $q = $_POST['quem'] ?? '';
  if (!hash_equals($_SESSION['tok'], $_POST['tok'] ?? '') || !is_string($q) || !isset($quem[$q])) { $erro = 'Sessão expirada. Recarregue a página.'; }
  else {
    $chave = 'odm_' . bin2hex(random_bytes(24));
    $ok = file_put_contents($quem[$q]['arq'], json_encode(['hash' => hash('sha256', $chave), 'criada_em' => date('c'), 'por' => $usuario]), LOCK_EX);
    if ($ok === false) { $chave = ''; $erro = 'Não consegui gravar a chave no servidor.'; } else { @chmod($quem[$q]['arq'], 0600); $nova = $q; }
  }
}
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Chaves · Odontomari</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f6f6f7;color:#1d1d1f}
header{background:#b8121b;color:#fff;padding:18px 16px}header h1{margin:0;font-size:20px}
main{max-width:640px;margin:0 auto;padding:16px;line-height:1.5}
.box{background:#fff;border:1px solid #e4e4e7;border-radius:14px;padding:16px;margin-bottom:14px}
.box h2{margin:0 0 6px;font-size:18px}
.chave{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:15px;word-break:break-all;background:#fff4e5;border-radius:10px;padding:14px;user-select:all}
button{padding:13px 16px;border-radius:10px;font-size:16px;font-weight:700;border:0;background:#b8121b;color:#fff;width:100%}
.aviso{background:#fff4e5;color:#8a4b00;border-radius:10px;padding:14px;margin-bottom:14px}
</style></head><body>
<header><h1>Chaves de acesso</h1></header><main>
<?php if (!$protegida): ?>
  <div class="aviso"><b>Página sem senha.</b> Só funciona depois que a pasta tv/aprovar for protegida no cPanel.</div>
<?php else: ?>
  <?php if ($erro): ?><div class="aviso"><?= $e($erro) ?></div><?php endif; ?>
  <?php foreach ($quem as $id => $q):
    $existe = is_file($q['arq']);
    $quando = $existe ? (json_decode((string)file_get_contents($q['arq']), true)['criada_em'] ?? '') : ''; ?>
    <div class="box">
      <h2><?= $e($q['nome']) ?></h2>
      <?php if ($nova === $id): ?>
        <b>Chave nova (aparece só agora):</b><p class="chave"><?= $e($chave) ?></p>
        <p><?= $q['onde'] ?> Não mande por conversa, e-mail ou mensagem. Ao sair desta página ela não aparece mais.</p>
      <?php else: ?>
        <p><?= $existe ? 'Já existe uma chave' . ($quando ? ' (criada em ' . $e(date('d/m/Y H:i', strtotime($quando))) . ')' : '') . '. Gerar outra <b>cancela esta</b> na hora.' : 'Ainda não existe chave.' ?></p>
        <form method="post"<?php if ($existe): ?> onsubmit="return confirm('A chave atual de <?= $e($q['nome']) ?> vai parar de funcionar. Gerar outra?')"<?php endif; ?>>
          <input type="hidden" name="tok" value="<?= $e($_SESSION['tok']) ?>"><input type="hidden" name="quem" value="<?= $e($id) ?>">
          <button><?= $existe ? 'Gerar nova chave: ' : 'Gerar chave: ' ?><?= $e($q['nome']) ?></button></form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
</main></body></html>
