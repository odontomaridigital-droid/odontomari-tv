<?php
/* GET /api-social/status.php
   Mostra o que está esperando aprovação, o que foi recusado (com o motivo escrito pela Dra.) e as datas já ocupadas.
   Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_metodo('GET');
exige_chave();

$aguardando = [];
foreach (glob(SOCIAL . '/entrada/*.mp4') ?: [] as $v) {
  $n = basename($v, '.mp4');
  if (nome_valido($n) && is_file(SOCIAL . '/entrada/' . $n . '.txt')) $aguardando[] = $n;
}
sort($aguardando);

$recusados = [];
foreach (glob(SOCIAL . '/recusados/*.json') ?: [] as $j) {
  $d = le_json($j);
  if (empty($d['nome'])) continue;
  $recusados[] = ['nome' => $d['nome'], 'quem_criou' => $d['origem'] ?? '', 'motivo' => $d['motivo'] ?? '', 'quando' => $d['quando'] ?? ''];
}
usort($recusados, function ($a, $b) { return strcmp($b['quando'], $a['quando']); });

$aprovados = [];
foreach (glob(SOCIAL . '/publicar/vertical/*.mp4') ?: [] as $v) {
  $n = basename($v, '.mp4');
  if (nome_valido($n)) $aprovados[] = $n;
}
sort($aprovados);

$datas = [];
foreach (array_merge($aprovados, $aguardando) as $n) $datas[substr($n, 0, 10)][] = $n;
ksort($datas);

responde(200, ['ok' => true, 'gerado_em' => date('c'),
  'aguardando_aprovacao' => $aguardando,
  'aprovados_na_fila' => $aprovados,
  'recusados' => array_slice($recusados, 0, 50),
  'datas_ocupadas' => $datas]);
