<?php
/* POST /api-social/respondido.php   (JSON)   O Muse avisa o resultado de cada resposta aprovada.
   { "plataforma": "instagram", "id": "17890123", "ok": true }
   { "plataforma": "tiktok",    "id": "7312...",  "ok": false, "erro": "o que aconteceu" }
   Com ok:false a resposta fica na fila e volta em /respostas.php (até 3 tentativas).
   Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_metodo('POST');
exige_chave();
$j = corpo_json(20000);
com_dirs();
$chave = com_chave($j['plataforma'] ?? '', $j['id'] ?? '');
if ($chave === '') responde(400, ['ok' => false, 'erro' => 'plataforma ou id inválido']);
$orig = SOCIAL . "/comentarios/aprovados/$chave.json";
if (!is_file($orig)) responde(404, ['ok' => false, 'erro' => 'não há resposta aprovada com esse id (já enviada ou desfeita?)']);
$c = le_json($orig);
if (($j['ok'] ?? false) === true) {
  $c['enviado_em'] = date('c');
  $dest = SOCIAL . "/comentarios/enviados/$chave.json";
  file_put_contents($dest, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
  @unlink($orig);
  responde(200, ['ok' => true, 'situacao' => 'registrada como publicada']);
}
$c['tentativas'] = (int)($c['tentativas'] ?? 0) + 1;
$c['erro'] = txt($j['erro'] ?? '', 200);
file_put_contents($orig, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
responde(200, ['ok' => true, 'situacao' => 'falha registrada', 'tentativas' => $c['tentativas']]);
