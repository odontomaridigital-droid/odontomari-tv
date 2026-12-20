<?php
/* POST /api-social/comentarios.php   (JSON)   O Muse envia comentários novos com uma resposta sugerida.
   Nada é publicado: cada comentário espera a aprovação da Dra. Marinalva ou do Fernando na página de aprovação.
   Cabeçalho obrigatório: X-Chave.

   { "comentarios": [ { "id": "17890123", "plataforma": "instagram", "post": "2026-12-21-tema",
                        "autor": "@nome", "quando": "2026-12-22T10:00:00-03:00",
                        "texto": "texto do comentário", "categoria": "agendamento",
                        "resposta_sugerida": "texto da resposta" } ] }
   categoria: agendamento | duvida_saude | elogio | reclamacao | outro.  Até 100 comentários por envio. */
require __DIR__ . '/_comum.php';
exige_metodo('POST');
exige_chave();
$j = corpo_json(400000);
$lista = $j['comentarios'] ?? null;
if (!is_array($lista) || !$lista) responde(400, ['ok' => false, 'erro' => 'envie {"comentarios": [ ... ]}']);
com_dirs();

$novos = 0; $repetidos = 0; $invalidos = [];
foreach (array_slice($lista, 0, 100) as $c) {
  if (!is_array($c)) { $invalidos[] = '?'; continue; }
  $pl = $c['plataforma'] ?? '';
  $chave = com_chave($pl, $c['id'] ?? '');
  $texto = txt($c['texto'] ?? '', 1000);
  if ($chave === '' || $texto === '') { $invalidos[] = (string)($c['id'] ?? '?'); continue; }
  $existe = false;
  foreach (['pendentes', 'aprovados', 'recusados', 'enviados'] as $d) if (is_file(SOCIAL . "/comentarios/$d/$chave.json")) $existe = true;
  if ($existe) { $repetidos++; continue; }
  $cat = in_array($c['categoria'] ?? '', COM_CATEGORIAS, true) ? $c['categoria'] : 'outro';
  $post = nome_valido($c['post'] ?? '') ? $c['post'] : '';
  $reg = ['id' => preg_replace('/[^A-Za-z0-9_.-]/', '', (string)$c['id']), 'plataforma' => $pl, 'post' => $post,
          'autor' => txt($c['autor'] ?? '', 60), 'quando' => txt($c['quando'] ?? '', 40), 'texto' => $texto, 'categoria' => $cat,
          'resposta_sugerida' => txt($c['resposta_sugerida'] ?? '', 300), 'recebido_em' => date('c')];
  $f = SOCIAL . "/comentarios/pendentes/$chave.json";
  if (file_put_contents($f, json_encode($reg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false) { @chmod($f, 0644); $novos++; }
}
responde(201, ['ok' => true, 'novos_aguardando_aprovacao' => $novos, 'ja_conhecidos' => $repetidos, 'invalidos' => $invalidos]);
