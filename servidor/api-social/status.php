<?php
/* GET /api-social/status.php
   Mostra o que está esperando aprovação (do Muse, em 'aguardando_aprovacao', e do robô, em 'aguardando_aprovacao_robo'), o que foi recusado (com o motivo escrito pela Dra.) e as datas já ocupadas.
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
// vídeos de TV (nome termina em -tv) ficam numa lista própria, fora das datas das redes
$e_tv = function ($n) { return substr($n, -3) === '-tv'; };
$tv_aguardando = array_values(array_filter($aguardando, $e_tv));
$aguardando = array_values(array_filter($aguardando, function ($n) use ($e_tv) { return !$e_tv($n); }));
$tv_json = le_json('/home1/odontomari/tv/muse-tv.json');
$tv_aprovados = [];
foreach (($tv_json['itens'] ?? []) as $x) $tv_aprovados[] = ['nome' => $x['nome'] ?? '', 'no_ar_de' => $x['de'] ?? '', 'ate' => $x['ate'] ?? ''];

// Posts criados pelo robô (ficam no GitHub e na tela de aprovação, não na pasta "entrada")
$robo_aguardando = [];
$cj = null;
$ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => "User-Agent: odontomari-api\r\n"]]);
$txt = @file_get_contents('https://raw.githubusercontent.com/odontomaridigital-droid/odontomari-tv/main/conteudo.json?t=' . time(), false, $ctx);
if ($txt) $cj = json_decode($txt, true);
$apr = le_json('/home1/odontomari/tv/aprovacoes.json');
$decididos = array_merge($apr['aprovados'] ?? [], $apr['recusados'] ?? []);
foreach (($cj['aguardando_aprovacao'] ?? []) as $it) {
  $n = $it['social']['nome'] ?? '';
  if (nome_valido($n) && !in_array($it['id'] ?? '', $decididos, true) && !is_file(SOCIAL . '/publicar/vertical/' . $n . '.mp4')) {
    $robo_aguardando[] = ['nome' => $n, 'titulo' => $it['titulo'] ?? '', 'fixo' => e_fixo($n), 'data_publicacao' => substr($n, 0, 10)];
  }
}

$recusados = [];
foreach (glob(SOCIAL . '/recusados/*.json') ?: [] as $j) {
  $d = le_json($j);
  if (empty($d['nome'])) continue;
  $recusados[] = ['destino' => ($e_tv($d['nome']) ? 'tv' : 'redes'), 'nome' => $d['nome'], 'quem_criou' => $d['origem'] ?? '', 'motivo' => $d['motivo'] ?? '', 'quando' => $d['quando'] ?? ''];
}
usort($recusados, function ($a, $b) { return strcmp($b['quando'], $a['quando']); });

$aprovados = [];
foreach (glob(SOCIAL . '/publicar/vertical/*.mp4') ?: [] as $v) {
  $n = basename($v, '.mp4');
  if (nome_valido($n)) $aprovados[] = $n;
}
sort($aprovados);

$datas = [];
foreach (array_merge($aprovados, $aguardando, array_column($robo_aguardando, 'nome')) as $n) $datas[substr($n, 0, 10)][] = $n;
ksort($datas);

$conta = function ($d) { return count(glob(SOCIAL . '/comentarios/' . $d . '/*.json') ?: []); };
$mets = glob(SOCIAL . '/metricas/*.json') ?: [];
sort($mets);

responde(200, ['ok' => true, 'gerado_em' => date('c'),
  'comentarios' => ['aguardando_aprovacao' => $conta('pendentes'), 'aprovados_para_publicar' => $conta('aprovados'), 'recusados' => $conta('recusados'), 'publicados' => $conta('enviados')],
  'metricas' => ['ultimo_envio' => $mets ? basename(end($mets), '.json') : null],
  'aguardando_aprovacao' => $aguardando,
  'aguardando_aprovacao_robo' => $robo_aguardando,
  'aprovados_na_fila' => $aprovados,
  'tv' => ['aguardando_aprovacao' => $tv_aguardando, 'aprovados_no_ar' => $tv_aprovados],
  'recusados' => array_slice($recusados, 0, 50),
  'datas_ocupadas' => $datas]);
