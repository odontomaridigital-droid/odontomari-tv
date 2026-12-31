<?php
/* GET /api-social/respostas.php   Devolve as respostas que a Dra. ou o Fernando JÁ APROVARAM e que o Muse ainda não publicou.
   O Muse publica exatamente o texto de "resposta" (sem mudar uma palavra) e depois avisa em /api-social/respondido.php.
   Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_metodo('GET');
exige_chave();
com_dirs();
$lista = [];
foreach (glob(SOCIAL . '/comentarios/aprovados/*.json') ?: [] as $f) {
  $c = le_json($f);
  if (empty($c['id']) || empty($c['resposta_final']) || (int)($c['tentativas'] ?? 0) >= 3) continue;
  $lista[] = ['id' => $c['id'], 'plataforma' => $c['plataforma'], 'post' => $c['post'] ?? '', 'autor' => $c['autor'] ?? '',
              'comentario' => $c['texto'] ?? '', 'resposta' => $c['resposta_final'], 'aprovado_em' => $c['decidido_em'] ?? ''];
}
usort($lista, function ($a, $b) { return strcmp($a['aprovado_em'], $b['aprovado_em']); });
responde(200, ['ok' => true, 'para_publicar' => $lista]);
