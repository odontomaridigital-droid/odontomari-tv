<?php
/* GET  /api-social/temas.php            -> devolve o temas.txt (texto puro)
   POST /api-social/temas.php  linha=... -> acrescenta uma linha ao temas.txt (até 300 caracteres, uma só linha)
   Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_chave();
$arq = SOCIAL . '/temas.txt';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  header('Content-Type: text/plain; charset=utf-8');
  header('Cache-Control: no-store');
  echo is_file($arq) ? file_get_contents($arq) : '';
  exit;
}
exige_metodo('POST');
$linha = trim((string)($_POST['linha'] ?? ''));
if ($linha === '' || preg_match('/[\r\n]/', $linha) || mb_strlen($linha, 'UTF-8') > 300 || !mb_check_encoding($linha, 'UTF-8')) {
  responde(400, ['ok' => false, 'erro' => 'envie uma única linha de texto UTF-8, com até 300 caracteres (campo "linha")']);
}
$linha = preg_replace('/^[#]+\s*/', '', $linha);   // ninguém cria comentário no lugar do cabeçalho
if (file_put_contents($arq, $linha . "\n", FILE_APPEND | LOCK_EX) === false) {
  responde(500, ['ok' => false, 'erro' => 'não consegui gravar']);
}
responde(201, ['ok' => true, 'linha' => $linha]);
