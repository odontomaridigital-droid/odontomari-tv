<?php
/* GET /api-social/baixar.php?arquivo=AAAA-MM-DD-tema.mp4  (ou .txt)
   Baixa um arquivo aprovado (pasta publicar/vertical). Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_metodo('GET');
exige_chave();

$arq = $_GET['arquivo'] ?? '';
if (!preg_match('/^(.+)\.(mp4|txt)$/', $arq, $m) || !nome_valido($m[1])) {
  responde(400, ['ok' => false, 'erro' => 'arquivo inválido']);
}
$caminho = SOCIAL . '/publicar/vertical/' . $arq;
if (!is_file($caminho)) responde(404, ['ok' => false, 'erro' => 'arquivo não encontrado na fila aprovada']);

header('Content-Type: ' . ($m[2] === 'mp4' ? 'video/mp4' : 'text/plain; charset=utf-8'));
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: attachment; filename="' . $arq . '"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
readfile($caminho);
